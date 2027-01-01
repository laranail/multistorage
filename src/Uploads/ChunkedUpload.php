<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Events\UploadAborted;
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;
use Simtabi\Laranail\MultiStorage\Events\UploadStarted;
use Simtabi\Laranail\MultiStorage\Contracts\UploadQuota;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Contracts\VerifiableUpload;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Uploads\Concerns\VerifiesInBackground;

/**
 * A resumable upload in small requests through the application, for any disk. The chunks wait on a
 * private Laravel disk; complete() joins them and hands the file to Uploader, so it passes the same
 * checks as any other upload. Every chunk must be exactly the expected size, so an upload can never
 * hold more bytes than it declared.
 */
final readonly class ChunkedUpload implements VerifiableUpload
{
    use VerifiesInBackground;

    public const int MAX_CHUNKS = 10000;

    public const string DIRECTORY = '.multistorage-chunks';

    public function __construct(
        private Uploader $uploader,
        private FileInspector $inspector,
        private SealedToken $tokens,
        private Dispatcher $events,
        private Container $container,
        private FileSlots $slots,
        private Repository $cache,
        private Factory $files,
        private MultiStorage $storage,
    ) {}

    /** @return array{upload: string, chunkSize: int, chunks: int, concurrency: int} */
    public function create(string $grant, string $name, int $size, string $mime, int|string|null $userId = null): array
    {
        $data = $this->tokens->open('grant', $grant, $userId);
        $profile = UploadProfile::fromArray($data['profile']);
        $user = $userId === null ? null : (string) $userId;
        $id = (string) Str::uuid();

        try {
            $name = $this->inspector->declared($profile, $name, $size, $mime);

            if ($this->container->bound(UploadQuota::class)) {
                $this->container->make(UploadQuota::class)->check($user, $size);
            }

            if ($profile->maxFiles !== null) {
                if (! $this->slots->available($data['id'], $profile->maxFiles)) {
                    throw new UploadRejected('files', 'No more files can be uploaded here.', 403);
                }

                $this->slots->take("pending:{$data['id']}", $profile->maxFiles, $id, $profile->ttl * 2);
            }
        } catch (UploadRejected $e) {
            $this->events->dispatch(new UploadRefused($e->reason, $e->getMessage(), $name, $user));

            throw $e;
        }

        $chunkSize = max($profile->chunkSize, (int) ceil($size / self::MAX_CHUNKS));
        $upload = compact('id', 'name', 'size', 'chunkSize') + ['profile' => $profile->toArray(), 'grant' => $data['id']];

        $this->events->dispatch(new UploadStarted($profile->disk ?? (string) config('laranail.multistorage.services.default', 'local'), $name, $size, $user));

        return [
            'upload'      => $this->tokens->seal('chunked', $upload, $userId, $profile->ttl),
            'chunkSize'   => $chunkSize,
            'chunks'      => (int) ceil($size / $chunkSize),
            'concurrency' => $profile->concurrency,
        ];
    }

    /**
     * Keep one chunk, numbered from 1. Sending it again replaces it.
     *
     * @param UploadedFile|string $chunk an uploaded file, or the path of a local one
     */
    public function put(string $upload, int $number, UploadedFile|string $chunk, int|string|null $userId = null): void
    {
        [$u] = $this->ticket($upload, $userId);
        $count = (int) ceil($u['size'] / $u['chunkSize']);

        if ($number < 1 || $number > $count) {
            throw new UploadRejected('parts', 'That chunk number is outside this upload.');
        }

        if ($this->cache->has($this->key('done', $u)) || $this->cache->has($this->key('cancelled', $u))) {
            throw new UploadRejected('gone', 'This upload is closed.', 409);
        }

        $source = $chunk instanceof UploadedFile ? ($chunk->isValid() ? (string) $chunk->getRealPath() : '') : $chunk;

        if ($source === '' || ! is_file($source)) {
            throw new UploadRejected('transfer', 'The chunk did not arrive completely.');
        }

        if ((int) filesize($source) !== $this->chunkBytes($u, $number)) {
            throw new UploadRejected('size', 'The chunk is not the expected size.', 413);
        }

        $stream = fopen($source, 'rb');

        try {
            if ($this->disk()->put($this->path($u, $number), $stream) === false) {
                throw new MultiStorageException('Could not keep the chunk.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * What has arrived, so a client can resume.
     *
     * @return array{received: list<int>, done: bool}
     */
    public function received(string $upload, int|string|null $userId = null): array
    {
        [$u] = $this->ticket($upload, $userId);

        if ($this->cache->has($this->key('cancelled', $u))) {
            throw new UploadRejected('gone', 'This upload was cancelled.', 409);
        }

        $received = [];

        foreach ($this->disk()->files(self::DIRECTORY . '/' . $u['id']) as $file) {
            $number = (int) basename($file);

            if ($this->disk()->size($file) === $this->chunkBytes($u, $number)) {
                $received[] = $number;
            }
        }

        sort($received);

        return ['received' => $received, 'done' => $this->cache->has($this->key('done', $u))];
    }

    /** Join the chunks, verify the file and store it. Safe to call again. */
    public function complete(string $upload, int|string|null $userId = null): StoredFile
    {
        [$u, $profile] = $this->ticket($upload, $userId);

        if (($done = $this->cache->get($this->key('done', $u))) !== null) {
            return new StoredFile(...$done);
        }

        $lock = $this->key('lock', $u);

        if (! $this->cache->add($lock, true, max(1, (int) config('laranail.multistorage.uploads.verify.timeout', 900)))) {
            throw new UploadRejected('busy', 'This upload is already being completed.', 409);
        }

        $joined = null;

        try {
            if ($this->cache->has($this->key('cancelled', $u))) {
                throw new UploadRejected('gone', 'This upload was cancelled.', 409);
            }

            $joined = $this->join($u);
            $file = $this->uploader->using($profile)->forUser($userId)->under($u['grant'])->store($joined, $u['name']);

            // Cancelled while it was being verified: take the file back.
            if ($this->cache->has($this->key('cancelled', $u))) {
                $this->storage->disk($file->disk)->delete($file->path);

                if ($profile->maxFiles !== null) {
                    $this->slots->release($u['grant'], $profile->maxFiles, $file->path);
                }

                throw new UploadRejected('gone', 'This upload was cancelled.', 409);
            }

            $this->cache->put($this->key('done', $u), get_object_vars($file), $profile->ttl);
        } catch (UploadRejected $e) {
            // A missing chunk can still arrive; anything else is final.
            if ($e->reason !== 'incomplete') {
                $this->discard($u, $profile);
            }

            throw $e;
        } finally {
            if ($joined !== null) {
                @unlink($joined);
            }

            $this->cache->forget($lock);
        }

        $this->discard($u, $profile);

        return $file;
    }

    /** Discard an upload that was not accepted. An accepted file is left alone. */
    public function abort(string $upload, int|string|null $userId = null): void
    {
        [$u, $profile] = $this->ticket($upload, $userId);

        if ($this->cache->has($this->key('done', $u))) {
            return;
        }

        $this->cache->put($this->key('cancelled', $u), true, $profile->ttl);
        $this->discard($u, $profile);
        $this->events->dispatch(new UploadAborted($u['name'], $userId === null ? null : (string) $userId));
    }

    /** @return array{array<string, mixed>, UploadProfile} */
    private function ticket(string $upload, int|string|null $userId): array
    {
        $u = $this->tokens->open('chunked', $upload, $userId);

        return [$u, UploadProfile::fromArray($u['profile'])];
    }

    /** The chunks as one local temporary file, which the caller removes. */
    private function join(array $u): string
    {
        $count = (int) ceil($u['size'] / $u['chunkSize']);

        for ($number = 1; $number <= $count; $number++) {
            if (! $this->disk()->exists($this->path($u, $number))) {
                throw new UploadRejected('incomplete', 'Some chunks have not arrived yet.', 409);
            }
        }

        $joined = (string) tempnam(sys_get_temp_dir(), 'ms-');
        $out = fopen($joined, 'wb');

        try {
            for ($number = 1; $number <= $count; $number++) {
                $in = $this->disk()->readStream($this->path($u, $number));

                if (! is_resource($in) || stream_copy_to_stream($in, $out) !== $this->chunkBytes($u, $number)) {
                    throw new MultiStorageException('Could not read a chunk back.');
                }

                fclose($in);
            }
        } catch (MultiStorageException $e) {
            @unlink($joined);

            throw $e;
        } finally {
            fclose($out);
        }

        return $joined;
    }

    private function discard(array $u, UploadProfile $profile): void
    {
        $this->disk()->deleteDirectory(self::DIRECTORY . '/' . $u['id']);

        if ($profile->maxFiles !== null) {
            $this->slots->release("pending:{$u['grant']}", $profile->maxFiles, $u['id']);
        }
    }

    private function chunkBytes(array $u, int $number): int
    {
        $count = (int) ceil($u['size'] / $u['chunkSize']);

        return $number < $count ? $u['chunkSize'] : $u['size'] - ($count - 1) * $u['chunkSize'];
    }

    private function disk(): Filesystem
    {
        return $this->files->disk((string) config('laranail.multistorage.uploads.chunks.disk', 'local'));
    }

    private function path(array $u, int $number): string
    {
        return self::DIRECTORY . "/{$u['id']}/{$number}";
    }

    private function key(string $what, array $u): string
    {
        return "laranail-multistorage:chunked:{$what}:{$u['id']}";
    }
}
