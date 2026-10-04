<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Providers;

use Override;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\Package\Tools\Package;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\Package\Tools\Providers\PackageServiceProvider;

/**
 * Entry point for laranail/multistorage.
 *
 * Registered through laranail/package-tools, like the rest of the family: the
 * config merges under `laranail.multistorage`, publishes to
 * `config/laranail/multistorage.php`, and its only publish tag is the
 * vendor-scoped `laranail::multistorage-config`.
 *
 * @internal Auto-discovered framework wiring; not part of the public API.
 */
final class MultiStorageServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laranail/multistorage')
            ->setPublishTagId('multistorage')
            ->hasConfigFile('multistorage');
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->singleton(
            MultiStorage::class,
            static fn (): MultiStorage => new MultiStorage(diskName: MultiStorageDiskEnum::LOCAL_DISK),
        );
    }
}
