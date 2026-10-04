<?php

namespace Simtabi\Laranail\MultiStorage\Providers;

use Illuminate\Support\ServiceProvider;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\MultiStorage;

class MultiStorageServiceProvider extends ServiceProvider
{
    private string $basePath = __DIR__.'/../../';

    public function register()
    {
        $this->mergeConfigFrom($this->basePath . 'config/multistorage.php', 'laranail.multistorage');

        $this->app->singleton(MultiStorage::class, function ($app) {
            return new MultiStorage(diskName: MultiStorageDiskEnum::LOCAL_DISK);
        });
    }

    public function boot()
    {
        $this->publishes([
            $this->basePath . 'config/multistorage.php' => config_path('laranail/multistorage.php'),
        // Vendor-scoped tag. The bare `config` tag is kept as a deprecated alias: it is shared with
        // every package that does the same, so publishing it copies all of their configs at once.
        ], ['laranail::multistorage-config', 'config']);
    }
}
