<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Backblaze B2 through its S3-compatible API: `https://s3.<region>.backblazeb2.com`, where the region
 * is the one shown on the bucket (for example `us-west-004`). Use an application key id and key.
 */
class BackblazeB2Service extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return "https://s3.{$region}.backblazeb2.com";
    }

    protected function defaultRegion(): string
    {
        return 'us-west-004';
    }
}
