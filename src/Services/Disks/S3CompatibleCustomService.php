<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Any other S3-compatible store. `endpoint` is required; path-style addressing is the default,
 * because most self-hosted stores need it. Set `use_path_style_endpoint` to false if yours does not.
 */
final class S3CompatibleCustomService extends S3CompatibleService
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
