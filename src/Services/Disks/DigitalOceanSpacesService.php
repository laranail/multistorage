<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * DigitalOcean Spaces: `https://<region>.digitaloceanspaces.com` (nyc3, ams3, sgp1, fra1, ...).
 */
class DigitalOceanSpacesService extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return "https://{$region}.digitaloceanspaces.com";
    }

    protected function defaultRegion(): string
    {
        return 'nyc3';
    }
}
