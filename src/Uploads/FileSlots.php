<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use Illuminate\Contracts\Cache\Repository;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

/**
 * Counts the files one grant has had accepted. Each slot is taken with an atomic add, so concurrent
 * uploads cannot take the same one, and taking a slot again for the same path changes nothing.
 * The cache must be shared by every server that handles uploads.
 */
final readonly class FileSlots
{
    private const string PREFIX = 'laranail-multistorage:slot:';

    public function __construct(private Repository $cache) {}

    public function available(string $grant, int $max): bool
    {
        for ($slot = 1; $slot <= $max; $slot++) {
            if (! $this->cache->has(self::PREFIX . "{$grant}:{$slot}")) {
                return true;
            }
        }

        return false;
    }

    /** @throws UploadRejected */
    public function take(string $grant, int $max, string $path, int $ttl): void
    {
        for ($slot = 1; $slot <= $max; $slot++) {
            $key = self::PREFIX . "{$grant}:{$slot}";

            if ($this->cache->add($key, $path, $ttl) || $this->cache->get($key) === $path) {
                return;
            }
        }

        throw new UploadRejected('files', 'No more files can be uploaded here.', 403);
    }

    public function release(string $grant, int $max, string $path): void
    {
        for ($slot = 1; $slot <= $max; $slot++) {
            $key = self::PREFIX . "{$grant}:{$slot}";

            if ($this->cache->get($key) === $path) {
                $this->cache->forget($key);
            }
        }
    }
}
