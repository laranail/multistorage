# Changelog

All notable changes to `laranail/multistorage` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.4] - 2027-01-01

### Changed

- File types come from the `MimeType` enum of [laranail/mime-types](https://github.com/laranail/mime-types),
  now required. Behaviour is unchanged. Add its VCS repository, and those of `laranail/console` and
  `laranail/enumerator`, to your `composer.json` before upgrading.

## [0.1.3] - 2027-01-01

### Added

- Docs: edge cases and reason codes, and recipes for upload modes, API clients, attaching uploads to
  records, quotas and scanners, and image processing.
- `uppy.js`: use Uppy 6 as the interface with any upload mode, through `useMultistorage(uppy, uploader)`.

### Fixed

- Retrying a refused upload starts a new one. It used to reuse the ticket, and a retried chunked
  upload left its chunks behind.

### Changed

- A queued upload no longer waits for ever without a queue worker, or with an `array` or `null`
  cache: the request checks the file itself and logs a warning.
- Chunked uploads keep their pieces on the destination disk, not the Laravel `local` disk, so
  several servers need no extra setup. `LARANAIL_MULTISTORAGE_CHUNK_DISK` still overrides it.
- `prune-uploads` is scheduled daily by the package (`LARANAIL_MULTISTORAGE_PRUNE=false` to turn
  off) and finds the disks itself. If you scheduled it, remove your entry.

## [0.1.2] - 2027-01-01

### Added

- `ChunkedUpload`: resumable uploads in small requests to any disk, with routes, `uploader.chunked()`
  and `mode="chunked"` on the component.
- Batches: `Uploader::storeMany()`, the `uploads/batch` route and `uploader.addAll()`.
- `UploadStarted`, `UploadRefused` and `UploadAborted` events, and optional mail alerts for refusals.
- `laranail::multistorage.prune-uploads` removes abandoned chunked and direct uploads.
- `UploadProfile::queued()` verifies direct and chunked uploads in a job, so large files are not bound by the
  request timeout. `complete` answers 202 until it finishes; `uploader.js` waits by itself.
  `illuminate/bus`, `illuminate/console`, `illuminate/notifications` and `illuminate/queue` are
  declared in `require`.

### Fixed

- An upload cancelled while it is being completed is no longer accepted.
- A config file published by an earlier release no longer makes newer profile settings "unknown".

## [0.1.1] - 2027-01-01

### Security

- Direct uploads are assembled under `.pending/` and moved into place only after every check, so
  an unchecked object never sits at a usable path. Add a lifecycle expiry for that prefix.
- Repeating `complete` can no longer delete an accepted file.
- A grant may have only `maxFiles` direct uploads unfinished at once.
- With a folder set, a path or folder name containing a `..` segment now throws
  `MultiStorageException`. Before, `setFolder('users/5')` followed by `../6/file` read user 6's file.
- `FileSecurityUtility::sanitizeFilePath()` now removes the leading dots of the first segment too,
  so `.htaccess` is no longer returned as a hidden file.
- **Behaviour change:** the DigitalOcean Spaces disk no longer defaults to public files. Set
  `LARANAIL_MULTISTORAGE_DO_VISIBILITY=public` to keep the old behaviour. A config file published
  earlier still says `public` until you change it.

### Added

- A server-side file limit per grant: the `maxFiles` profile setting, 20 by default.
- `ClamAvScanner`, turned on by `LARANAIL_MULTISTORAGE_CLAMAV`.
- `UploadProfile`, a fluent and immutable description of what an upload may be, with safe defaults
  under `uploads.defaults`.
- `Uploader` (through the application, any disk) and `DirectUpload` (S3 multipart straight to the
  bucket), with content-based type checks, generated names, part-size verification and hooks for a
  quota and a file scanner. Both raise `UploadCompleted`.
- `Downloader`: streamed downloads with ranges, safe headers, signed URLs and expiring links.
- An optional JSON API, off by default (`LARANAIL_MULTISTORAGE_HTTP`), and encrypted upload grants.
- Dependency-free `uploader.js` and `downloader.js`, and `<x-laranail-multistorage::uploader />`.
- `ext-fileinfo`, `ext-mbstring`, `aws/aws-sdk-php`, `illuminate/routing`, `illuminate/view`,
  `symfony/http-foundation` and `symfony/mime` are declared in `require`.

### Fixed

- Full downloads from S3 disks stream instead of fetching the whole object first.
- A comma-separated `.txt` file is no longer refused; the stored extension follows the type.
- `Uploader` ignores a folder set on the shared default disk.
- The JavaScript uploader gives the same file added twice two uploads, never asks for more than
  100 part URLs, and the component's Remove button cannot be counted twice.
- **Behaviour change:** `delete`, `retrieve`, `exists`, `copy`, `move`, `copyTo`, `url`,
  `temporaryUrl` and `fetchFileInfo` raise `FileOperationFailed`, a `MultiStorageException` that is
  also a Flysystem `FilesystemException`. Code catching a narrower Flysystem class must change.
- A paused JavaScript upload keeps `start()` pending instead of rejecting it, and stops even with
  a transport that ignores the abort signal.
- OneDrive rebuilds its client when the access token is renewed, so long-running workers no longer
  fail once the first token expires.
- The FTP and SFTP disks failed with an error when an application had an adapter older than 3.13, because
  Laravel 13 passes an option those do not know. Composer now refuses `league/flysystem-ftp` and
  `league/flysystem-sftp-v3` below 3.13 beside this package.

## [0.1.0] - 2026-10-19

### Added

- **Every disk works.** One implementation of every operation, in `MultiStorageServiceTemplate`,
  runs against the Laravel filesystem each disk builds on first use. Until now twelve of the fourteen
  disks were stubs whose `upload` and `delete` did nothing and whose `retrieve`/`exists`/`copy`/`move`
  threw a `TypeError`.
- **Fifteen S3-compatible disks share `S3CompatibleService`**, each deriving its endpoint from its
  region: Amazon S3, Cloudflare R2 (from `account_id`), Contabo, Backblaze B2, iDrive e2, Storj, Wasabi
  and DigitalOcean Spaces, plus new **MinIO, Hetzner, Akamai (Linode), Scaleway, Vultr, OVHcloud** and a
  generic **S3-compatible** disk for any other endpoint. `league/flysystem-aws-s3-v3` is now required.
- New disks: **FTP, SFTP, Google Cloud Storage and Azure Blob Storage**. With Bunny, Dropbox, Google
  Drive and OneDrive, they use an adapter package that is suggested rather than required; using one
  that is not installed throws with the `composer require` line to run.
- **Box** through the package's own `Support\Box\BoxAdapter`, since no maintained Flysystem 3
  adapter exists.
- Dropbox, OneDrive and Box take long-lived credentials (a refresh token, or an app's client id and
  secret) and exchange them for access tokens on demand, cached by `Support\Auth\OAuthTokenFetcher`.
  Their access tokens expire within hours, so a disk configured with one stopped working the same day.
- `copyTo()` and `moveTo()` between disks (streamed), `url()`, `temporaryUrl()`, `filesystem()` and
  `path()` on every service; `MultiStorage::disk()`, `serviceClass()` and `serviceFor()`;
  `MultiStorageDiskEnum::label()`. The container resolves `MultiStorageInterface` to the default disk.
- `withCompression()` runs PNG, JPEG, WebP and AVIF content through an `ImageCompressor` (TinyPNG by
  default) before writing. `tinify/tinify` was required and `tinify_key` configured, but nothing
  called them.
- Every setting has a `LARANAIL_MULTISTORAGE_*` environment variable. `TINIFY_API_KEY`, `KABATI_FOLDER`
  and the `DO_*` names are still read as fallbacks.
- `docs/tools/disks.md`: every disk, its endpoint, settings and package.
- `Support\MultiStorageConfig`, the one place that knows the config key (`KEY`), its deprecated bare
  fallback (`LEGACY_KEY`) and the once-per-process deprecation. `ServiceConfigTrait::fetchAllConfigs()`
  delegates to it.
- A `Quick start guide and usage` section in the README.

### Changed

- **Test credentials are generated at run time.** Secrets and tokens in the tests come from
  `TestCredentials` instead of literals, which secret scanning reported as leaks. A guard test
  fails on any literal left behind. The `laranail/package-tools` floor is now `^0.1.10`, which
  adds a second check: every purpose passed to `TestCredentials` must be a single plain lowercase
  word, because secret scanning reads a compound purpose as the password itself.
- `illuminate/contracts`, `illuminate/filesystem` are now declared in `require` at `^13.0`. `src/` imports them, and they were only arriving transitively.
- The service provider registers through `laranail/package-tools`, like the rest of the laranail
  family. The config still merges under `laranail.multistorage` and publishes to
  `config/laranail/multistorage.php`; the package's own file is now `config/multistorage.php`.
- The config publishes under `laranail::multistorage-config`. The bare `config` tag still works
  (deprecated) -- it is shared with every package that does the same.
- CI runs the test suite, which until now did not exist.
- CI gates formatting: `composer pint` runs Pint with the family's shared config
  (`vendor/laranail/package-tools/pint.json`) in `--test` mode. `laravel/pint ^1.32` is a dev
  dependency, with `pint`, `pint-fix`, `format`, `lint` and `test` composer scripts. The tree is
  formatted to that config, which adds `declare(strict_types=1)` to 21 source files and the config file.

### Deprecated

- A config kept under the bare `multistorage` key is still honoured, and now says so: the first read
  in each process raises one `E_USER_DEPRECATED` naming `laranail.multistorage` and the
  `laranail::multistorage-config` publish tag (`Support\MultiStorageConfig::reportLegacyKey()`). The
  fallback was silent until now. `MultiStorageConfig::LEGACY_KEY` is itself `@deprecated`.
- The bare `config` publish tag.

### Removed

- The bare `config` publish tag. It was shared with every package that registers the same word, so
  `vendor:publish --tag=config` copied all of their configs at once. Use
  `--tag=laranail::multistorage-config`.

### Fixed

- `LocalStorageService` failed to load: its `retrieve(): mixed` was incompatible with the template's
  `retrieve(): static`. The provider's singleton built it, so resolving `MultiStorage` or its facade
  was a fatal error. `MultiStorageInterface::retrieve()` now declares `mixed` (an implementation that
  returns `static` remains compatible) and returns the contents, or `null` when the file is missing.
- `FlareR2Service` failed to load: it redeclared the template's protected `$client` as private.
- `MultiStorageDiskEnum::BUNNY` had no factory arm, and `new MultiStorage()` without a disk
  dereferenced null instead of using `services.default`, as documented.
- `setFolder()` is applied to every path. Without a call, paths are unchanged.
- A write that fails throws `MultiStorageException` instead of reporting success.
- `copy()` and `move()` on S3-compatible stores no longer read the source ACL (`GetObjectAcl`), which
  R2, B2 and others do not implement. Amazon S3 keeps it; any disk can set `retain_visibility`.
- The `local` disk's config entry was named "Cloudflare R2".
- The README named the community inbox as the vulnerability address; it is security@simtabi.com.
- **Configuration is read where the provider registers it.** `ServiceConfigTrait` read the bare
  `multistorage` key while the defaults and the published file live at `laranail.multistorage`,
  so every disk service received an empty config. It now reads `laranail.multistorage`.
- `MultiStorageException` declares `?Exception $previous`, which PHP 8.4 deprecates leaving implicit.
