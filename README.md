# laranail/multistorage

[![Latest tag](https://img.shields.io/github/v/tag/laranail/multistorage?style=flat-square&label=version)](https://github.com/laranail/multistorage/releases)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> Upload, manage, and remove files across 25 storage disks in Laravel — S3 and every major S3-compatible store, Google Cloud Storage, Azure, Dropbox, Google Drive, OneDrive, Box, Bunny, FTP and SFTP — through one fluent API, with optional TinyPNG image compression.

Requires PHP `^8.4.1 || ^8.5` and Laravel `^13.0`.

## Install

```bash
composer require laranail/multistorage
php artisan vendor:publish --provider="Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider"
```

## Quick start guide and usage

### Getting started

1. Publish the config, which writes `config/laranail/multistorage.php`:

   ```bash
   php artisan vendor:publish --provider="Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider"
   ```

2. Set the credentials for the disks you use in `.env`. Every setting has a
   `LARANAIL_MULTISTORAGE_*` variable, for example `LARANAIL_MULTISTORAGE_WASABI_KEY`; the
   [Disks](docs/tools/disks.md) page lists them. The local disk needs none.

3. For FTP, SFTP, Google Cloud Storage, Azure, Bunny, Dropbox, Google Drive or OneDrive, install that
   disk's adapter, for example `composer require spatie/flysystem-dropbox`. The S3-compatible disks
   and Box need nothing more.

### Usage

```php
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$storage = (new MultiStorage(MultiStorageDiskEnum::LOCAL_DISK))->getService();

$storage->upload('uploads/avatar.png', $request->file('avatar'));

$storage->exists('uploads/avatar.png'); // true

$storage->delete('uploads/avatar.png');
```

Switch to a cloud disk and upload into a folder:

```php
$storage = (new MultiStorage(MultiStorageDiskEnum::WASABI))->getService();

$storage->setFolder('uploads')->upload('avatar.png', $request->file('avatar'));   // uploads/avatar.png

$storage->copyTo(app(MultiStorage::class)->disk('cloudflare_r2'), 'avatar.png');  // mirror to R2
```

The full walkthrough is in [Getting started](docs/getting-started.md); everything else is in the [documentation index](#documentation).

## <a name="documentation"></a>Documentation

Full documentation is at **[opensource.simtabi.com/documentation/laranail/multistorage](https://opensource.simtabi.com/documentation/laranail/multistorage/)** — installation, getting started, the fluent API, the supported disks, image compression, and configuration.

### Reference

- [Uploads](docs/tools/uploads.md) — profiles, validation, server, chunked, batch and direct multipart uploads.
- [Events, alerts and cleanup](docs/tools/events.md) — events, notifications, queued work and pruning.
- [Downloads](docs/tools/downloads.md) — safe streaming, ranges and expiring links.
- [HTTP API](docs/tools/http-api.md) — the optional JSON routes and grants.
- [JavaScript clients](docs/tools/javascript.md) — headless uploader, downloader and the Blade component.

### Guides

- [Edge cases](docs/edge-cases.md) — what happens when an upload does not go to plan, and every reason code.

### Recipes

- [Choose an upload mode](docs/recipes/choose-an-upload-mode.md) — server, chunked, direct and batch, with examples.
- [Upload from an API client](docs/recipes/headless-api.md) — token authentication and curl.
- [Attach uploads to your records](docs/recipes/attach-uploads-to-records.md) — events, validation and downloads.
- [Limit and scan uploads](docs/recipes/limit-and-scan-uploads.md) — quotas, scanners and alerts.
- [Process images after upload](docs/recipes/process-images.md) — thumbnails and location data.
- [Upload directly to S3](docs/recipes/upload-directly-to-s3.md) — bucket setup and the component.

## Stability

Pre-1.0. Every disk is implemented and each one's construction and settings are tested; the shared
operations are tested end to end on the local disk, on S3 through the AWS SDK's mock handler, and on
Box against a stateful fake of its API. The hosted drives (Dropbox, Google Drive, OneDrive) and the
other stores have not been run against a live account in CI.

Constraints resolve `^0.1`; new SemVer minors begin at 1.0.

## Contributing & security

Issues and PRs are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities per
[SECURITY.md](SECURITY.md) (security@simtabi.com); participation follows the [Code of Conduct](CODE_OF_CONDUCT.md).

## License

MIT © Simtabi LLC. See [LICENSE](LICENSE).
