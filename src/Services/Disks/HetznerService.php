<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Hetzner Object Storage: `https://<region>.your-objectstorage.com` (fsn1, nbg1, hel1).
 */
final class HetznerService extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return "https://{$region}.your-objectstorage.com";
    }

    protected function defaultRegion(): string
    {
        return 'fsn1';
    }
}
