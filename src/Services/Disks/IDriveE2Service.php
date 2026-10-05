<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * iDrive e2. Each account has its own endpoint (shown in the e2 console), so `endpoint` is required.
 */
class IDriveE2Service extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function defaultPathStyle(): bool
    {
        return true;
    }

    protected function requiredSettings(): array
    {
        return [...parent::requiredSettings(), 'endpoint'];
    }
}
