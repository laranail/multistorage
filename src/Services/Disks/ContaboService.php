<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Contabo Object Storage: `https://<region>.contabostorage.com` (eu2, usc1, sin1, ...). Contabo requires path-style addressing.
 */
class ContaboService extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        return "https://{$region}.contabostorage.com";
    }

    protected function defaultRegion(): string
    {
        return 'eu2';
    }

    protected function defaultPathStyle(): bool
    {
        return true;
    }
}
