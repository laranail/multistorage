# Installation

Install `laranail/multistorage`, publish its config, and configure the disks you need. See the
[Documentation index](../README.md#documentation).

## Requirements

- PHP `^8.4.1 || ^8.5`
- Laravel `^13.0` (the `MultiStorageServiceProvider` is auto-discovered)

## Install

```bash
composer require laranail/multistorage
```

## Publish the config

```bash
php artisan vendor:publish --provider="Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider"
```

This publishes `config/laranail/multistorage.php`. Set the credentials for the disks you intend to use (see
[Configuration](configuration.md)) and, optionally, a `TINIFY_API_KEY` to compress images on upload.

## Next steps

- [Getting started](getting-started.md) — upload + delete a file.
- [Configuration](configuration.md) — every config key + per-disk credentials.
- [Storage API](tools/api.md) — the full service method reference.

---

[← Docs index](../README.md#documentation)
