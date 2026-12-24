<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature\Architecture;

use Composer\Semver\Semver;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ComposerManifestTest extends TestCase
{
    /**
     * Laravel 13 passes `detectMimeTypeUsingPath`, which these adapters accept from 3.13. `suggest` and
     * `require-dev` do not bind an application, so only `conflict` keeps an older one out of it.
     */
    #[TestWith(['league/flysystem-ftp'])]
    #[TestWith(['league/flysystem-sftp-v3'])]
    public function test_an_application_cannot_install_an_adapter_laravel_does_not_work_with(string $package): void
    {
        $manifest = $this->manifest();
        $conflict = $manifest['conflict'][$package] ?? '';

        $this->assertNotSame('', $conflict, "{$package} has no conflict entry.");
        $this->assertTrue(Semver::satisfies('3.10.3', $conflict));
        $this->assertFalse(Semver::satisfies('3.13.0', $conflict));
        $this->assertFalse(Semver::satisfies('3.10.3', $manifest['require-dev'][$package]));
        $this->assertTrue(Semver::satisfies('3.13.0', $manifest['require-dev'][$package]));
        $this->assertStringContainsString("({$manifest['require-dev'][$package]})", $manifest['suggest'][$package]);
    }

    /** Package metadata is public, so it names a shared inbox and never a person's own address. */
    public function test_authors_use_a_shared_inbox(): void
    {
        $addresses = array_column($this->manifest()['authors'], 'email');

        $this->assertCount(2, $addresses);
        $this->assertSame(['opensource@simtabi.com'], array_values(array_unique($addresses)));
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../../composer.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
