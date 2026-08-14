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

## <a name="documentation"></a>Documentation

Full documentation is at **[opensource.simtabi.com/documentation/laranail/multistorage](https://opensource.simtabi.com/documentation/laranail/multistorage/)** — installation, getting started, the fluent API, the supported disks, image compression, and configuration.

## Stability

Pre-1.0 and **not yet covered by tests** — `tests/` is empty, so CI validates
`composer.json` and lints the source and nothing more. Treat the fluent API as
settled and the individual disk services as unproven until each has coverage.
The DigitalOcean Spaces service in particular has a superseded scratch copy
kept out of the repository.

Constraints resolve `^0.1`; new SemVer minors begin at 1.0.

## Contributing & security

Issues and PRs are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities per
[SECURITY.md](SECURITY.md) (opensource@simtabi.com); participation follows the [Code of Conduct](CODE_OF_CONDUCT.md).

## License

MIT © Simtabi LLC. See [LICENSE](LICENSE).
