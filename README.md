# laranail/multistorage

[![Latest tag](https://img.shields.io/github/v/tag/laranail/multistorage?style=flat-square&label=version)](https://github.com/laranail/multistorage/releases)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> Upload, manage, and remove assets across many cloud storage disks in Laravel — one fluent API (`upload`/`update`/`delete`/`rename`/`copy`/`move`/`retrieve`/`exists`), 14 providers selected by `MultiStorageDiskEnum`, with optional TinyPNG image compression.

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

2. Set the credentials for the disks you intend to use in that file (see
   [Configuration](docs/configuration.md)) and, optionally, a `TINIFY_API_KEY` in `.env` to compress
   images on upload. The local disk needs no credentials.

### Usage

```php
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$storage = (new MultiStorage(MultiStorageDiskEnum::LOCAL_DISK))->getService();

$storage->upload('uploads/avatar.png', file_get_contents($request->file('avatar')->path()));

$storage->exists('uploads/avatar.png'); // true

$storage->delete('uploads/avatar.png');
```

Switch to a cloud disk and upload into a folder:

```php
$storage = (new MultiStorage(MultiStorageDiskEnum::WASABI))->getService();

$storage->setFolder('uploads')->upload('avatar.png', file_get_contents($tmpPath));
```

The full walkthrough is in [Getting started](docs/getting-started.md); everything else is in the [documentation index](#documentation).

## <a name="documentation"></a>Documentation

Full documentation is at **[opensource.simtabi.com/documentation/laranail/multistorage](https://opensource.simtabi.com/documentation/laranail/multistorage/)** — installation, getting started, the fluent API, the supported disks, image compression, and configuration.

## Stability

Pre-1.0 and **barely covered by tests**: the suite pins how configuration is
read and published, and nothing else. Only the local disk is implemented; the
other disk services are declared but their `upload`, `exists` and `delete` are
not written yet, so treat them as unavailable rather than unproven.
The DigitalOcean Spaces service in particular has a superseded scratch copy
kept out of the repository.

Constraints resolve `^0.1`; new SemVer minors begin at 1.0.

## Contributing & security

Issues and PRs are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities per
[SECURITY.md](SECURITY.md) (opensource@simtabi.com); participation follows the [Code of Conduct](CODE_OF_CONDUCT.md).

## License

MIT © Simtabi LLC. See [LICENSE](LICENSE).
