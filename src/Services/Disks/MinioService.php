<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * MinIO, or any self-hosted MinIO-compatible server. `endpoint` is required, and path-style addressing is the default.
 */
final class MinioService extends S3CompatibleService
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
