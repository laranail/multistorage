<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Traits\ServiceConfigTrait;
use Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider;

/**
 * The provider registers the defaults at `laranail.multistorage` and publishes to
 * config/laranail/multistorage.php, but ServiceConfigTrait read the bare `multistorage` key. Every
 * service therefore received an empty config: credentials set as the docs describe were never read.
 */
final class ConfigTest extends TestCase
{
    public function test_it_reads_the_config_the_provider_registers(): void
    {
        $all = $this->reader()->fetchAllConfigs();

        $this->assertArrayHasKey('services', $all);
        $this->assertNull(Config::get('multistorage'));
    }

    public function test_a_service_receives_the_credentials_set_for_it(): void
    {
        Config::set('laranail.multistorage.services.all.wasabi.config.bucket', 'acme-invoices');

        $config = $this->reader()->fetchServiceConfig(MultiStorageDiskEnum::WASABI);

        $this->assertSame('acme-invoices', $config['config']['bucket'] ?? null);
    }

    /** An application that kept a config under the bare key keeps its override. */
    public function test_a_config_under_the_old_bare_key_still_wins(): void
    {
        Config::set('multistorage', ['services' => ['all' => ['wasabi' => ['config' => ['bucket' => 'legacy-bucket']]]]]);

        $config = $this->reader()->fetchServiceConfig(MultiStorageDiskEnum::WASABI);

        $this->assertSame('legacy-bucket', $config['config']['bucket'] ?? null);
    }

    /** The publish tag was the bare word `config`, shared with every package that does the same. */
    public function test_it_publishes_under_a_vendor_scoped_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(MultiStorageServiceProvider::class, 'laranail::multistorage-config');

        $this->assertNotEmpty($paths);
        $this->assertStringEndsWith('laranail/multistorage.php', array_values($paths)[0]);
    }

    /** The bare `config` tag published every package's config at once; the provider no longer registers it. */
    public function test_it_registers_no_bare_config_tag(): void
    {
        $this->assertSame([], ServiceProvider::pathsToPublish(MultiStorageServiceProvider::class, 'config'));
        $this->assertContains('laranail::multistorage-config', ServiceProvider::publishableGroups());
    }

    private function reader(): object
    {
        return new class
        {
            use ServiceConfigTrait;
        };
    }
}
