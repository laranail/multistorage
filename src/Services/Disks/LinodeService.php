<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Akamai (Linode) Object Storage: `https://<region>.linodeobjects.com` (us-east-1, eu-central-1, ...).
 */
final class LinodeService extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return "https://{$region}.linodeobjects.com";
    }
}
