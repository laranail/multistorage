<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support;

/**
 * One place that knows where this package's configuration lives.
 *
 * The provider registers the defaults at `laranail.multistorage`. Until 2026-10 they were read from
 * the bare `multistorage` key, which sits in Laravel's flat config map beside every other package's.
 * A config an application still keeps under the bare key is honoured, deprecated, and says so once
 * per process. Republish with `--tag=laranail::multistorage-config`, which writes
 * config/laranail/multistorage.php.
 */
final class MultiStorageConfig
{
    public const string KEY = 'laranail.multistorage';

    /**
     * @deprecated Since 0.1 (2026-10). Read and publish at {@see self::KEY}. Still honoured as a
     *             fallback; the earliest release that could stop honouring it is the next minor after 0.1.
     */
    public const string LEGACY_KEY = 'multistorage';

    private static bool $legacyReported = false;

    /**
     * The whole configuration block: the bare block when an application still keeps its services
     * there (deprecated), otherwise the scoped one.
     *
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        if (config(self::LEGACY_KEY . '.services') !== null) {
            self::reportLegacyKey();

            return (array) config(self::LEGACY_KEY, []);
        }

        return (array) config(self::KEY, []);
    }

    /**
     * Emit one E_USER_DEPRECATED per process when an application configures the package at the bare
     * key. Returns whether this call emitted it.
     */
    public static function reportLegacyKey(): bool
    {
        if (self::$legacyReported || ! config()->has(self::LEGACY_KEY)) {
            return false;
        }

        self::$legacyReported = true;

        trigger_error(
            'laranail/multistorage: configuration under the bare "multistorage" key is deprecated. '
            . 'Move it to "laranail.multistorage" -- republish with '
            . '`php artisan vendor:publish --tag=laranail::multistorage-config`, which writes '
            . 'config/laranail/multistorage.php. The bare key will stop being read in the next minor after 0.1.',
            E_USER_DEPRECATED,
        );

        return true;
    }

    /**
     * @internal Test seam: forget that the deprecation was emitted.
     */
    public static function resetLegacyReport(): void
    {
        self::$legacyReported = false;
    }
}
