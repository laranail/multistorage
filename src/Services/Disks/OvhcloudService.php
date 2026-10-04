<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * OVHcloud Object Storage: `https://s3.<region>.io.cloud.ovh.net` (gra, sbg, bhs, de, uk, waw, ...).
 */
final class OvhcloudService extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return "https://s3.{$region}.io.cloud.ovh.net";
    }

    protected function defaultRegion(): string
    {
        return 'gra';
    }
}
