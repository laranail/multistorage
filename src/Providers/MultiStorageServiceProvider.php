<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Providers;

use Override;
use Illuminate\Console\Scheduling\Schedule;
use Simtabi\Laranail\Package\Tools\Package;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Uploads\ClamAvScanner;
use Simtabi\Laranail\MultiStorage\Support\TinifyCompressor;
use Simtabi\Laranail\MultiStorage\Contracts\ImageCompressor;
use Simtabi\Laranail\MultiStorage\Console\PruneUploadsCommand;
use Simtabi\Laranail\MultiStorage\Listeners\AlertOnRefusedUpload;
use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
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
            ->hasConfigFile('multistorage')
            ->hasViews()
            ->hasCommand(PruneUploadsCommand::class)
            ->hasRoutesWhen('laranail.multistorage.http.enabled', 'api');
    }

    #[Override]
    public function packageBooted(): void
    {
        $clamav = (array) $this->app['config']->get('laranail.multistorage.uploads.clamav');

        $this->app['events']->listen(UploadRefused::class, AlertOnRefusedUpload::class);

        // Runs with the application's ordinary scheduler, so nobody has to remember to add it.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if ($this->app['config']->get('laranail.multistorage.uploads.prune', true)) {
                $schedule->command('laranail::multistorage.prune-uploads')->daily()->withoutOverlapping();
            }
        });

        // An application's own scanner wins.
        if (! empty($clamav['address']) && ! $this->app->bound(FileScanner::class)) {
            $this->app->bind(FileScanner::class, static fn (): FileScanner => new ClamAvScanner((string) $clamav['address'], (float) ($clamav['timeout'] ?? 30)));
        }

        if ($this->app->runningInConsole()) {
            $this->publishes(
                [dirname(__DIR__, 2) . '/resources/assets' => public_path('vendor/laranail/multistorage/assets')],
                'laranail::multistorage-assets',
            );
        }
    }

    #[Override]
    public function packageRegistered(): void
    {
        // The configured default disk (`local` unless services.default says otherwise).
        $this->app->singleton(MultiStorage::class, static fn (): MultiStorage => new MultiStorage);

        $this->app->bind(
            MultiStorageInterface::class,
            static fn ($app): MultiStorageInterface => $app->make(MultiStorage::class)->getService(),
        );

        $this->app->singleton(
            ImageCompressor::class,
            static fn ($app): ImageCompressor => new TinifyCompressor($app['config']->get('laranail.multistorage.tinify_key')),
        );
    }
}
