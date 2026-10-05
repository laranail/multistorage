<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Storj through its hosted S3 gateway, `https://gateway.storjshare.io`, with S3 credentials generated in the Storj console.
 */
class StorjService extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return 'https://gateway.storjshare.io';
    }

    protected function defaultRegion(): string
    {
        return 'us1';
    }

    protected function defaultPathStyle(): bool
    {
        return true;
    }
}
