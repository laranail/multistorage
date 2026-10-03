# Changelog

All notable changes to `laranail/multistorage` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- **Configuration is read where the provider registers it.** `ServiceConfigTrait` read the bare
  `multistorage` key while the defaults and the published file live at `laranail.multistorage`,
  so every disk service received an empty config. It now reads `laranail.multistorage`.
- `MultiStorageException` declares `?Exception $previous`, which PHP 8.4 deprecates leaving implicit.

### Changed

- The config publishes under `laranail::multistorage-config`. The bare `config` tag still works
  (deprecated) -- it is shared with every package that does the same.
- CI runs the test suite, which until now did not exist.

### Deprecated

- A config kept under the bare `multistorage` key is still honoured.
- The bare `config` publish tag.

### Added

- A `Quick start` section in the README, on the local disk -- the one disk implemented today.
