<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support;

use Illuminate\Contracts\Cache\Repository;

/**
 * The disks that resumable uploads have gone to, so that pruning needs no list. Losing it only
 * delays a cleanup until the next upload to that disk.
 */
final readonly class UploadDisks
{
    private const string KEY = 'laranail-multistorage:upload-disks';

    public function __construct(private Repository $cache) {}

    public function remember(string $disk): void
    {
        $known = (array) $this->cache->get(self::KEY, []);

        if (! in_array($disk, $known, true)) {
            $this->cache->forever(self::KEY, [...$known, $disk]);
        }
    }

    /** @return list<string> the default disk and every remembered one */
    public function all(): array
    {
        $default = (string) config('laranail.multistorage.services.default', 'local');

        return array_values(array_unique([$default, ...(array) $this->cache->get(self::KEY, [])]));
    }
}
