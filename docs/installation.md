# Installation

Install `laranail/multistorage`, publish its config, and configure the disks you need. See the
[Documentation index](../README.md#documentation).

## Requirements

- PHP `^8.4.1 || ^8.5`
- Laravel `^13.0` (the `MultiStorageServiceProvider` is auto-discovered)

## Install

The `laranail` packages are resolved from their repositories, which Composer reads only from your own
`composer.json`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/laranail/multistorage" },
        { "type": "vcs", "url": "https://github.com/laranail/mime-types" },
        { "type": "vcs", "url": "https://github.com/laranail/package-tools" },
        { "type": "vcs", "url": "https://github.com/laranail/console" },
        { "type": "vcs", "url": "https://github.com/laranail/enumerator" }
    ]
}
```

```bash
composer require laranail/multistorage
```

## Publish the config

```bash
php artisan vendor:publish --provider="Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider"
```

This publishes `config/laranail/multistorage.php`. Set the credentials for the disks you intend to use (see
[Configuration](configuration.md)) and, optionally, a TinyPNG key to compress images on upload.

## Install a disk's package

The S3-compatible disks need nothing more. FTP, SFTP, Google Cloud Storage, Azure Blob, Bunny,
Dropbox, Google Drive and OneDrive each use a Flysystem adapter that is suggested rather than
required, so an application installs only the ones it uses:

```bash
composer require league/flysystem-sftp-v3
```

The FTP and SFTP adapters must be 3.13 or later, which Laravel 13 needs. If your application has an older
one, Composer refuses to install this package until you update the adapter, for example:

```bash
composer require league/flysystem-sftp-v3:^3.13
```

The [Disks](tools/disks.md) page names the package for each. Using a disk whose package is missing
throws a `MultiStorageException` with the `composer require` line to run.

## Next steps

- [Getting started](getting-started.md) — upload + delete a file.
- [Configuration](configuration.md) — every config key + per-disk credentials.
- [Storage API](tools/api.md) — the full service method reference.
- [Disks](tools/disks.md) — every disk, its settings, and the package it needs.

---

[← Docs index](../README.md#documentation)
