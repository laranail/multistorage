<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use Throwable;
use Aws\S3\S3Client;
use Illuminate\Support\Str;
use Aws\S3\Exception\S3Exception;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Contracts\UploadQuota;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;
use Simtabi\Laranail\MultiStorage\Jobs\VerifyDirectUpload;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Contracts\SupportsDirectUpload;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

/**
 * The server side of an S3 multipart upload whose bytes go straight from the client to the bucket.
 * Headless: the HTTP routes are a thin wrapper over these five methods.
 *
 * The parts are assembled under PENDING, and the file is moved to its own key only after every check
 * passed. So an unchecked object never sits at a usable path, and a repeated request can never delete
 * an accepted file.
 *
 * All state is in the upload token, so there is no table to migrate.
 */
final readonly class DirectUpload
{
    public const int MAX_PARTS = 10000;

    public const int SIGN_BATCH = 100;

    /** Where unchecked uploads live. Give this prefix (under the disk's root) a lifecycle expiry. */
    public const string PENDING = '.pending/';

    public function __construct(
        private MultiStorage $storage,
        private FileInspector $inspector,
        private SealedToken $tokens,
        private Dispatcher $events,
        private Container $container,
        private FileSlots $slots,
        private Repository $cache,
    ) {}

    /**
     * @return array{upload: string, partSize: int, parts: int, concurrency: int}
     */
    public function create(string $grant, string $name, int $size, string $mime, int|string|null $userId = null): array
    {
        $data = $this->tokens->open('grant', $grant, $userId);
        $profile = UploadProfile::fromArray($data['profile']);
        $name = $this->inspector->declared($profile, $name, $size, $mime);
        $this->checkQuota($userId, $size);

        if ($profile->maxFiles !== null && ! $this->slots->available($data['id'], $profile->maxFiles)) {
            throw new UploadRejected('files', 'No more files can be uploaded here.', 403);
        }

        $mime = $this->inspector->canonical($mime, $name);

        $disk = $profile->disk ?? (string) config('laranail.multistorage.services.default', 'local');
        $service = $this->service($disk);

        $path = ltrim($profile->folder . '/' . Str::uuid() . '.' . $this->inspector->extensionFor($mime, $name), '/');

        // A grant can only have as many uploads unfinished as it may have files.
        if ($profile->maxFiles !== null) {
            $this->slots->take("pending:{$data['id']}", $profile->maxFiles, $path, $profile->ttl * 2);
        }

        try {
            $id = (string) $service->multipartClient()->createMultipartUpload([
                'Bucket'             => $service->bucket(),
                'Key'                => $service->objectKey(self::PENDING . $path),
                'ContentType'        => $mime,
                'ContentDisposition' => 'attachment',
            ])['UploadId'];
        } catch (Throwable $e) {
            $this->releasePending($profile, $data['id'], $path);

            throw $e;
        }

        $partSize = max($profile->partSize, (int) ceil($size / self::MAX_PARTS));
        $upload = compact('disk', 'path', 'id', 'name', 'size', 'mime', 'partSize') + ['profile' => $profile->toArray(), 'grant' => $data['id']];

        return [
            'upload'      => $this->tokens->seal('upload', $upload, $userId, $profile->ttl),
            'partSize'    => $partSize,
            'parts'       => (int) ceil($size / $partSize),
            'concurrency' => $profile->concurrency,
        ];
    }

    /**
     * Signed PUT URLs for a batch of parts.
     *
     * @param list<int> $numbers
     *
     * @return array<int, string>
     */
    public function sign(string $upload, array $numbers, int|string|null $userId = null): array
    {
        [$u, $profile, $service, $client, $target] = $this->open($upload, $userId);
        $last = (int) ceil($u['size'] / $u['partSize']);

        if ($numbers === [] || count($numbers) > self::SIGN_BATCH) {
            throw new UploadRejected('parts', 'Ask for 1 to ' . self::SIGN_BATCH . ' parts at a time.');
        }

        $urls = [];

        foreach ($numbers as $number) {
            if ($number < 1 || $number > $last) {
                throw new UploadRejected('parts', 'That part number is outside this upload.');
            }

            $command = $client->getCommand('UploadPart', $target + ['UploadId' => $u['id'], 'PartNumber' => $number]);
            $urls[$number] = (string) $client->createPresignedRequest($command, '+' . $profile->urlTtl . ' seconds')->getUri();
        }

        return $urls;
    }

    /**
     * The parts the store already has, so a client can resume.
     *
     * @return list<array{number: int, size: int, etag: string}>
     */
    public function parts(string $upload, int|string|null $userId = null): array
    {
        [$u, , , $client, $target] = $this->open($upload, $userId);

        try {
            return $this->listParts($client, $target + ['UploadId' => $u['id']]);
        } catch (S3Exception $e) {
            throw $this->gone($e);
        }
    }

    /**
     * Assemble the file, verify it, then move it into place. Safe to call again after a lost response
     * or a failure. A file that fails a check is removed before the exception is thrown.
     */
    public function complete(string $upload, int|string|null $userId = null): StoredFile
    {
        [$u, $profile, , $client, $pending, $final] = $this->open($upload, $userId);
        $multipart = $pending + ['UploadId' => $u['id']];

        try {
            $parts = $this->listParts($client, $multipart);
        } catch (S3Exception $e) {
            if ($e->getAwsErrorCode() !== 'NoSuchUpload') {
                throw $e;
            }

            // Already accepted: answer again, and leave whatever the application did with it alone.
            if ($client->doesObjectExistV2($final['Bucket'], $final['Key'])) {
                return $this->report($this->accepted($client, $final, $u, $profile), $userId);
            }

            if (! $client->doesObjectExistV2($pending['Bucket'], $pending['Key'])) {
                throw $this->gone($e);
            }

            $parts = null;
        }

        try {
            if ($parts !== null) {
                $this->assertParts($parts, $u, $client, $multipart);
                $client->completeMultipartUpload($multipart + ['MultipartUpload' => [
                    'Parts' => array_map(static fn (array $p): array => ['PartNumber' => $p['number'], 'ETag' => $p['etag']], $parts),
                ]]);
            }

            $file = $this->verify($client, $pending, $u, $profile, $userId);
        } catch (UploadRejected $e) {
            // A missing part can still arrive; anything else is final.
            if ($e->reason !== 'incomplete') {
                $client->deleteObject($pending);
                $this->releasePending($profile, $u['grant'], $u['path']);
            }

            throw $e;
        }

        if ($this->cache->has('laranail-multistorage:cancelled:' . $u['id'])) {
            $client->deleteObject($pending);

            // verify() has just counted it.
            if ($profile->maxFiles !== null) {
                $this->slots->release($u['grant'], $profile->maxFiles, $u['path']);
            }

            throw new UploadRejected('gone', 'This upload was cancelled.', 409);
        }

        $client->copy($pending['Bucket'], $pending['Key'], $final['Bucket'], $final['Key'], 'private');
        $client->deleteObject($pending);
        $this->releasePending($profile, $u['grant'], $u['path']);

        return $this->report($file, $userId);
    }

    /**
     * complete(), outside the request when the profile is queued(): returns null while a job is
     * verifying. Call again until it returns the file or throws the refusal. Otherwise the same as
     * complete().
     */
    public function finish(string $upload, int|string|null $userId = null): ?StoredFile
    {
        [$u, $profile] = $this->open($upload, $userId);

        if (! $profile->queued) {
            return $this->complete($upload, $userId);
        }

        $key = $this->stateKey($u);
        $timeout = max(1, (int) config('laranail.multistorage.uploads.verify.timeout', 900));

        // Only the caller that claims the upload starts a job. The claim outlives a dead worker by a minute.
        if ($this->cache->add($key, ['state' => 'running'], $timeout + 60)) {
            $job = (new VerifyDirectUpload($upload, $userId === null ? null : (string) $userId, $timeout))
                ->onConnection(config('laranail.multistorage.uploads.verify.connection'))
                ->onQueue(config('laranail.multistorage.uploads.verify.queue'));

            $this->container->make(Bus::class)->dispatch($job);
        }

        $state = $this->cache->get($key);

        return match ($state['state'] ?? null) {
            'done'    => new StoredFile(...$state['file']),
            'refused' => throw new UploadRejected($state['reason'], $state['message'], $state['status']),
            default   => null,
        };
    }

    /**
     * Run by the queued job: complete the upload and record what happened for finish() to report.
     *
     * @internal
     */
    public function settle(string $upload, ?string $userId): void
    {
        [$u, $profile] = $this->open($upload, $userId);

        try {
            $file = $this->complete($upload, $userId);
            $this->cache->put($this->stateKey($u), ['state' => 'done', 'file' => get_object_vars($file)], $profile->ttl);
        } catch (UploadRejected $e) {
            $this->cache->put($this->stateKey($u), ['state' => 'refused', 'reason' => $e->reason, 'message' => $e->getMessage(), 'status' => $e->status], $profile->ttl);
        }
    }

    /**
     * Drop the record of a job that died, so that it can be started again.
     *
     * @internal
     */
    public function forget(string $upload, ?string $userId): void
    {
        [$u] = $this->open($upload, $userId);

        $this->cache->forget($this->stateKey($u));
    }

    /** Discard an upload that was not accepted. An accepted file is left alone. */
    public function abort(string $upload, int|string|null $userId = null): void
    {
        [$u, $profile, , $client, $pending] = $this->open($upload, $userId);

        try {
            $client->abortMultipartUpload($pending + ['UploadId' => $u['id']]);
        } catch (S3Exception $e) {
            if ($e->getAwsErrorCode() !== 'NoSuchUpload') {
                throw $e;
            }

            // Assembled but never accepted, for instance because the scanner was down.
            $client->deleteObject($pending);
        }

        // Tells a job that is still verifying not to accept the file.
        $this->cache->put('laranail-multistorage:cancelled:' . $u['id'], true, $profile->ttl);
        $this->releasePending($profile, $u['grant'], $u['path']);
    }

    private function stateKey(array $u): string
    {
        return 'laranail-multistorage:verify:' . $u['id'];
    }

    private function report(StoredFile $file, int|string|null $userId): StoredFile
    {
        $this->events->dispatch(new UploadCompleted($file, $userId === null ? null : (string) $userId));

        return $file;
    }

    private function accepted(S3Client $client, array $final, array $u, UploadProfile $profile): StoredFile
    {
        $size = (int) $client->headObject($final)['ContentLength'];
        $checksum = $profile->checksum ? $this->cache->get('laranail-multistorage:checksum:' . $u['id']) : null;

        return new StoredFile($u['disk'], $u['path'], $u['name'], $size, $u['mime'], $checksum);
    }

    private function releasePending(UploadProfile $profile, string $grant, string $path): void
    {
        if ($profile->maxFiles !== null) {
            $this->slots->release("pending:{$grant}", $profile->maxFiles, $path);
        }
    }

    /**
     * @return array{array<string, mixed>, UploadProfile, SupportsDirectUpload, S3Client, array{Bucket: string, Key: string}, array{Bucket: string, Key: string}}
     */
    private function open(string $upload, int|string|null $userId): array
    {
        $u = $this->tokens->open('upload', $upload, $userId);
        $service = $this->service($u['disk']);

        return [
            $u,
            UploadProfile::fromArray($u['profile']),
            $service,
            $service->multipartClient(),
            ['Bucket' => $service->bucket(), 'Key' => $service->objectKey(self::PENDING . $u['path'])],
            ['Bucket' => $service->bucket(), 'Key' => $service->objectKey($u['path'])],
        ];
    }

    private function service(string $disk): SupportsDirectUpload
    {
        $service = $this->storage->disk($disk);

        return $service instanceof SupportsDirectUpload
            ? $service
            : throw new MultiStorageException("The [{$disk}] disk does not support direct uploads. Upload through the server instead.");
    }

    /** @return list<array{number: int, size: int, etag: string}> */
    private function listParts(S3Client $client, array $multipart): array
    {
        $parts = [];
        $marker = 0;

        do {
            $page = $client->listParts($multipart + ['PartNumberMarker' => $marker]);

            foreach ($page['Parts'] ?? [] as $part) {
                $parts[] = ['number' => (int) $part['PartNumber'], 'size' => (int) $part['Size'], 'etag' => (string) $part['ETag']];
            }

            $marker = (int) ($page['NextPartNumberMarker'] ?? 0);
        } while ($page['IsTruncated'] ?? false);

        return $parts;
    }

    /**
     * A signed URL cannot fix a part's size, so the sizes are checked before assembly. A missing part
     * is retryable; a wrong size is not, and discards the upload.
     */
    private function assertParts(array $parts, array $u, S3Client $client, array $multipart): void
    {
        $count = (int) ceil($u['size'] / $u['partSize']);

        foreach ($parts as $part) {
            $expected = $part['number'] < $count ? $u['partSize'] : $u['size'] - ($count - 1) * $u['partSize'];

            if ($part['number'] > $count || $part['size'] !== $expected) {
                $client->abortMultipartUpload($multipart);

                throw new UploadRejected('size', 'The uploaded parts do not match the declared file.', 413);
            }
        }

        if (count($parts) !== $count) {
            throw new UploadRejected('incomplete', 'Some parts have not arrived yet.', 409);
        }
    }

    private function verify(S3Client $client, array $target, array $u, UploadProfile $profile, int|string|null $userId): StoredFile
    {
        $size = (int) $client->headObject($target)['ContentLength'];

        if ($size !== $u['size']) {
            throw new UploadRejected('size', 'The stored file is not the declared size.', 413);
        }

        $head = (string) $client->getObject($target + ['Range' => 'bytes=0-' . (min($size, FileInspector::HEAD_BYTES) - 1)])['Body'];
        $type = $this->inspector->content($profile, $head, $u['name'], $u['mime']);

        // The object is served with the declared type, so the bytes have to be that type.
        if ($type['mime'] !== $u['mime']) {
            throw new UploadRejected('type', 'The file is not the type it was declared as.');
        }

        // A repeated "complete" must not count an accepted file against the quota and delete it.
        $this->checkQuota($userId, $size);

        $scan = $this->container->bound(FileScanner::class);
        $checksum = null;

        if ($scan || $profile->checksum) {
            $copy = tmpfile();

            try {
                $client->getObject($target + ['SaveAs' => stream_get_meta_data($copy)['uri']]);

                if ($profile->checksum) {
                    $checksum = (string) hash_file('sha256', stream_get_meta_data($copy)['uri']);
                }

                if ($scan) {
                    $stream = fopen(stream_get_meta_data($copy)['uri'], 'rb');
                    $this->container->make(FileScanner::class)->scan($stream);
                    fclose($stream);
                }
            } finally {
                fclose($copy);
            }
        }

        // Last, so a file that failed any other check never uses up the grant.
        if ($profile->maxFiles !== null) {
            $this->slots->take($u['grant'], $profile->maxFiles, $u['path'], $profile->ttl * 2);
        }

        if ($checksum !== null) {
            $this->cache->put('laranail-multistorage:checksum:' . $u['id'], $checksum, $profile->ttl * 2);
        }

        return new StoredFile($u['disk'], $u['path'], $u['name'], $size, $type['mime'], $checksum);
    }

    private function checkQuota(int|string|null $userId, int $bytes): void
    {
        if ($this->container->bound(UploadQuota::class)) {
            $this->container->make(UploadQuota::class)->check($userId === null ? null : (string) $userId, $bytes);
        }
    }

    private function gone(S3Exception $e): S3Exception|UploadRejected
    {
        return $e->getAwsErrorCode() === 'NoSuchUpload' ? new UploadRejected('gone', 'This upload no longer exists.', 409) : $e;
    }
}
