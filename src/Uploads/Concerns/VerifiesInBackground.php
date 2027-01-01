<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads\Concerns;

use Throwable;
use Psr\Log\LoggerInterface;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Cache\Repository as CacheRepository;
use Simtabi\Laranail\MultiStorage\Jobs\VerifyUpload;
use Simtabi\Laranail\MultiStorage\Uploads\StoredFile;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

/**
 * finish() for an upload with a complete() method: the same work, in a queued job when the profile
 * asks for it. Uses the class's $cache and $container.
 */
trait VerifiesInBackground
{
    abstract public function complete(string $upload, int|string|null $userId = null): StoredFile;

    /**
     * complete(), outside the request when the profile is queued(): returns null while a job is
     * verifying. Call again until it returns the file or throws the refusal.
     */
    public function finish(string $upload, int|string|null $userId = null): ?StoredFile
    {
        [$u, $profile] = $this->ticket($upload, $userId);

        if (! $profile->queued) {
            return $this->complete($upload, $userId);
        }

        if (! $this->workersCanSeeTheCache()) {
            $this->container->make(LoggerInterface::class)->warning('laranail/multistorage: the cache store is private to one process, so a queued upload is checked in the request.');

            return $this->complete($upload, $userId);
        }

        $key = $this->stateKey($u);
        $timeout = max(1, (int) config('laranail.multistorage.uploads.verify.timeout', 900));

        // Only the caller that claims the upload starts a job. The claim outlives a dead worker by a minute.
        if ($this->cache->add($key, ['state' => 'queued', 'at' => time()], $timeout + 60)) {
            $job = (new VerifyUpload(static::class, $upload, $userId === null ? null : (string) $userId, $timeout))
                ->onConnection(config('laranail.multistorage.uploads.verify.connection'))
                ->onQueue(config('laranail.multistorage.uploads.verify.queue'));

            $this->container->make(Bus::class)->dispatch($job);
        }

        $this->checkHereIfNoWorkerDid($u, $upload, $userId);

        $state = $this->cache->get($key);

        // Reported once, so the client can send what is missing, or try again, and ask anew.
        if (($state['state'] ?? null) === 'failed' || in_array($state['reason'] ?? null, ['incomplete', 'busy'], true)) {
            $this->release($u);
        }

        return match ($state['state'] ?? null) {
            'done'    => new StoredFile(...$state['file']),
            'refused' => throw new UploadRejected($state['reason'], $state['message'], $state['status']),
            'failed'  => throw new UploadRejected('unavailable', 'The file could not be checked. Try again.', 503),
            default   => null,
        };
    }

    public function settle(string $upload, ?string $userId): void
    {
        [$u, $profile] = $this->ticket($upload, $userId);

        // The job and a request that gave up waiting for it must not both check the file.
        if (! $this->cache->add($this->stateKey($u) . ':started', true, max(1, (int) config('laranail.multistorage.uploads.verify.timeout', 900)) + 60)) {
            return;
        }

        try {
            $file = $this->complete($upload, $userId);
            $this->cache->put($this->stateKey($u), ['state' => 'done', 'file' => get_object_vars($file)], $profile->ttl);
        } catch (UploadRejected $e) {
            $this->cache->put($this->stateKey($u), ['state' => 'refused', 'reason' => $e->reason, 'message' => $e->getMessage(), 'status' => $e->status], $profile->ttl);
        }
    }

    public function abandon(string $upload, ?string $userId): void
    {
        [$u, $profile] = $this->ticket($upload, $userId);

        $this->cache->put($this->stateKey($u), ['state' => 'failed'], $profile->ttl);
    }

    /** @return array{array<string, mixed>, UploadProfile} */
    abstract private function ticket(string $upload, int|string|null $userId): array;

    /** With no worker running the upload would wait for ever, so after a while the request does the work. */
    private function checkHereIfNoWorkerDid(array $u, string $upload, int|string|null $userId): void
    {
        $verify = (array) config('laranail.multistorage.uploads.verify');
        $after = array_key_exists('fallback_after', $verify) ? $verify['fallback_after'] : 60;
        $state = $this->cache->get($this->stateKey($u));

        if (! $after || ($state['state'] ?? null) !== 'queued' || time() - $state['at'] < (int) $after || $this->cache->has($this->stateKey($u) . ':started')) {
            return;
        }

        $this->container->make(LoggerInterface::class)->warning("laranail/multistorage: no queue worker picked up an upload within {$after} seconds, so it is checked in the request.");

        try {
            $this->settle($upload, $userId === null ? null : (string) $userId);
        } catch (Throwable $e) {
            $this->release($u);

            throw $e;
        }
    }

    /** An array or null store cannot carry a worker's answer back, unless the "worker" is this process. */
    private function workersCanSeeTheCache(): bool
    {
        $connection = config('laranail.multistorage.uploads.verify.connection') ?? config('queue.default');

        if (in_array(config("queue.connections.{$connection}.driver"), ['sync', 'deferred'], true)) {
            return true;
        }

        $store = $this->cache instanceof CacheRepository ? $this->cache->getStore() : null;

        return ! $store instanceof ArrayStore && ! $store instanceof NullStore;
    }

    private function release(array $u): void
    {
        $this->cache->forget($this->stateKey($u));
        $this->cache->forget($this->stateKey($u) . ':started');
    }

    private function stateKey(array $u): string
    {
        return 'laranail-multistorage:verify:' . $u['id'];
    }
}
