<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Traits\ServiceConfigTrait;
use Simtabi\Laranail\MultiStorage\Support\MultiStorageConfig;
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

        $config = $this->withCapturedDeprecations(
            fn (): array => $this->reader()->fetchServiceConfig(MultiStorageDiskEnum::WASABI),
        )['result'];

        $this->assertSame('legacy-bucket', $config['config']['bucket'] ?? null);
    }

    /** The bare-key fallback used to be silent; it now says so, once per process, naming the scoped key. */
    public function test_reading_the_old_bare_key_emits_one_deprecation_per_process(): void
    {
        Config::set('multistorage', ['services' => ['all' => ['wasabi' => ['config' => ['bucket' => 'legacy-bucket']]]]]);

        $captured = $this->withCapturedDeprecations(function (): void {
            $reader = $this->reader();
            $reader->fetchServiceConfig(MultiStorageDiskEnum::WASABI);
            $reader->fetchAllConfigs();
            $this->reader()->fetchServiceConfig(MultiStorageDiskEnum::LOCAL_DISK);
        });

        $this->assertCount(1, $captured['deprecations']);
        $this->assertStringContainsString('"laranail.multistorage"', $captured['deprecations'][0]);
        $this->assertStringContainsString('laranail::multistorage-config', $captured['deprecations'][0]);
    }

    public function test_the_scoped_config_emits_no_deprecation(): void
    {
        $captured = $this->withCapturedDeprecations(
            fn (): array => $this->reader()->fetchServiceConfig(MultiStorageDiskEnum::WASABI),
        );

        $this->assertSame([], $captured['deprecations']);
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

    /**
     * Run $callback with E_USER_DEPRECATED captured rather than reported, starting from a process
     * that has not yet emitted the bare-key deprecation.
     *
     * @return array{result: mixed, deprecations: list<string>}
     */
    private function withCapturedDeprecations(callable $callback): array
    {
        MultiStorageConfig::resetLegacyReport();
        $deprecations = [];

        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $result = $callback();
        } finally {
            restore_error_handler();
            MultiStorageConfig::resetLegacyReport();
        }

        return ['result' => $result, 'deprecations' => $deprecations];
    }

    private function reader(): object
    {
        return new class
        {
            use ServiceConfigTrait;
        };
    }
}
