<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads\Concerns;

use Illuminate\Contracts\Bus\Dispatcher as Bus;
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

        $key = $this->stateKey($u);
        $timeout = max(1, (int) config('laranail.multistorage.uploads.verify.timeout', 900));

        // Only the caller that claims the upload starts a job. The claim outlives a dead worker by a minute.
        if ($this->cache->add($key, ['state' => 'running'], $timeout + 60)) {
            $job = (new VerifyUpload(static::class, $upload, $userId === null ? null : (string) $userId, $timeout))
                ->onConnection(config('laranail.multistorage.uploads.verify.connection'))
                ->onQueue(config('laranail.multistorage.uploads.verify.queue'));

            $this->container->make(Bus::class)->dispatch($job);
        }

        $state = $this->cache->get($key);

        // Reported once, so the client can send what is missing, or try again, and ask anew.
        if (($state['state'] ?? null) === 'failed' || in_array($state['reason'] ?? null, ['incomplete', 'busy'], true)) {
            $this->cache->forget($key);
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

    private function stateKey(array $u): string
    {
        return 'laranail-multistorage:verify:' . $u['id'];
    }
}
