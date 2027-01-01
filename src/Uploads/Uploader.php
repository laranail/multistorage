<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use Throwable;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Container\Container;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Contracts\UploadQuota;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

/**
 * Upload through the application, to any disk. Headless: no request, view or route needed.
 *
 *     $uploader->using(UploadProfile::make()->folder('avatars'))->forUser($id)->store($file);
 *
 * Large files on the S3 disks are sent in parts by the AWS SDK.
 */
final class Uploader
{
    private ?UploadProfile $profile = null;

    private ?string $userId = null;

    private ?string $sha256 = null;

    private ?string $grant = null;

    public function __construct(
        private readonly MultiStorage $storage,
        private readonly FileInspector $inspector,
        private readonly Dispatcher $events,
        private readonly Container $container,
        private readonly FileSlots $slots,
    ) {}

    public function using(UploadProfile $profile): self
    {
        $clone = clone $this;
        $clone->profile = $profile;

        return $clone;
    }

    public function forUser(int|string|null $userId): self
    {
        $clone = clone $this;
        $clone->userId = $userId === null ? null : (string) $userId;

        return $clone;
    }

    /** Count the file against the profile's maxFiles under this id, normally a grant's. */
    public function under(?string $grantId): self
    {
        $clone = clone $this;
        $clone->grant = $grantId;

        return $clone;
    }

    /** Refuse the file unless its SHA-256 is this. */
    public function expectSha256(?string $hash): self
    {
        $clone = clone $this;
        $clone->sha256 = $hash === null ? null : strtolower($hash);

        return $clone;
    }

    /**
     * @param UploadedFile|string $file an uploaded file, or the path of a local one
     *
     * @throws UploadRejected
     */
    public function store(UploadedFile|string $file, ?string $name = null): StoredFile
    {
        try {
            return $this->write($file, $name);
        } catch (UploadRejected $e) {
            $given = $name ?? ($file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file));
            $this->events->dispatch(new UploadRefused($e->reason, $e->getMessage(), $given, $this->userId));

            throw $e;
        }
    }

    /**
     * store() for several files. One refused file does not stop the others; any other failure does.
     *
     * @param iterable<UploadedFile|string> $files
     *
     * @return array{stored: list<StoredFile>, refused: list<array{name: string, reason: string, message: string}>}
     */
    public function storeMany(iterable $files): array
    {
        $stored = $refused = [];

        foreach ($files as $file) {
            try {
                $stored[] = $this->store($file);
            } catch (UploadRejected $e) {
                $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);
                $refused[] = ['name' => $name, 'reason' => $e->reason, 'message' => $e->getMessage()];
            }
        }

        return ['stored' => $stored, 'refused' => $refused];
    }

    private function write(UploadedFile|string $file, ?string $name): StoredFile
    {
        $profile = $this->profile ?? UploadProfile::make();

        if ($file instanceof UploadedFile && ! $file->isValid()) {
            throw new UploadRejected('transfer', 'The file did not arrive completely.');
        }

        $source = $file instanceof UploadedFile ? (string) $file->getRealPath() : $file;
        $name ??= $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);

        if (! is_file($source) || ! is_readable($source)) {
            throw new UploadRejected('transfer', 'The file could not be read.');
        }

        $size = (int) filesize($source);
        $head = (string) file_get_contents($source, length: FileInspector::HEAD_BYTES);
        $declared = $file instanceof UploadedFile ? (string) $file->getClientMimeType() : (string) mime_content_type($source);

        // The declared type is only a hint here: the bytes are already on hand.
        $name = $this->inspector->declared($profile, $name, $size, null);
        $type = $this->inspector->content($profile, $head, $name, $declared);
        $checksum = $profile->checksum || $this->sha256 !== null ? (string) hash_file('sha256', $source) : null;

        if ($this->sha256 !== null && ! hash_equals($this->sha256, (string) $checksum)) {
            throw new UploadRejected('checksum', 'The checksum does not match.');
        }

        if ($this->container->bound(UploadQuota::class)) {
            $this->container->make(UploadQuota::class)->check($this->userId, $size);
        }

        $path = ltrim($profile->folder . '/' . Str::uuid() . '.' . $type['extension'], '/');
        $limited = $this->grant !== null && $profile->maxFiles !== null;

        if ($limited) {
            $this->slots->take($this->grant, $profile->maxFiles, $path, $profile->ttl * 2);
        }

        $disk = $profile->disk ?? config('laranail.multistorage.services.default', 'local');
        $disk = $disk instanceof MultiStorageDiskEnum ? $disk->value : (string) $disk;
        $stream = fopen($source, 'rb');
        $written = false;

        try {
            if ($this->container->bound(FileScanner::class)) {
                $this->container->make(FileScanner::class)->scan($stream);
                rewind($stream);
            }

            // Always a fresh service: the shared default one may carry a folder set elsewhere.
            $service = $this->storage->disk($disk);
            // Written with the visibility, so a private file is never public on a public disk.
            $written = $service->filesystem()->put($service->path($path), $stream, ['visibility' => $profile->visibility]);
        } catch (MultiStorageException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new MultiStorageException("Could not write the upload: {$e->getMessage()}", 0, $e);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }

            // A file that was never written does not use up the grant.
            if ($limited && $written === false) {
                $this->slots->release($this->grant, $profile->maxFiles, $path);
            }
        }

        if ($written === false) {
            throw new MultiStorageException('Could not write the upload.');
        }

        $stored = new StoredFile($disk, $path, $name, $size, $type['mime'], $checksum);

        $this->events->dispatch(new UploadCompleted($stored, $this->userId));

        return $stored;
    }
}
