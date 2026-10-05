<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Cloudflare R2. The endpoint is derived from the account id
 * (`https://<account_id>.r2.cloudflarestorage.com`); R2 ignores the region, which the SDK still requires, so it is `auto`.
 */
class FlareR2Service extends S3CompatibleService
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function endpointFor(string $region): ?string
    {
        $account = $this->setting('account_id');

        return $account === null ? null : "https://{$account}.r2.cloudflarestorage.com";
    }

    protected function requiredSettings(): array
    {
        return $this->setting('endpoint') === null
            ? [...parent::requiredSettings(), 'account_id']
            : parent::requiredSettings();
    }

    protected function defaultRegion(): string
    {
        return 'auto';
    }

    protected function defaultPathStyle(): bool
    {
        return true;
    }
}
