# Architecture

How a disk is selected and an operation is dispatched. See the [Documentation index](../README.md#documentation).

## The moving parts

- **`MultiStorage`** — the entry point. Constructed with an optional `MultiStorageDiskEnum` (the
  configured default otherwise); `getService()` returns that disk's service, `disk()` returns another
  one. `serviceClass()` is the one place a disk is mapped to its service, as an exhaustive `match`.
- **`MultiStorageDiskEnum`** — the 25 supported disks, each with a `label()`. See [Disks](tools/disks.md).
- **`MultiStorageInterface`** — the operation contract. See [Storage API](tools/api.md).
- **`MultiStorageServiceTemplate`** — every operation, implemented once, against an
  `Illuminate\Contracts\Filesystem\Filesystem` returned by `buildFilesystem()`.
- **`S3CompatibleService`** — `buildFilesystem()` for the fifteen S3-compatible disks; each provider
  class only supplies its endpoint, default region and addressing style.
- **`Services/Disks/*`** — one class per disk, each a `buildFilesystem()` (and for S3, a few defaults).
- **`Support\Box\BoxAdapter`** — a Flysystem adapter over the Box API, since no maintained one exists.
- **`Support\Auth\OAuthTokenFetcher`** — exchanges long-lived credentials for the short-lived tokens
  Dropbox, Microsoft Graph and Box require, and caches them.
- **`Contracts\ImageCompressor`** — what `withCompression()` calls; bound to `TinifyCompressor`.
- **`ServiceConfigTrait`** — resolves a disk's entry from `config('laranail.multistorage.*')`.
- **`Uploads\*`, `Downloads\Downloader`** — profile-checked uploads and safe downloads; the routes in
  `routes/api.php` and the JavaScript clients are thin layers over them. Upload state travels in
  encrypted tokens (`Support\SealedToken`), so there are no tables.

## Flow

1. `new MultiStorage($disk)->getService()` creates the disk's service with its config entry. Nothing
   is connected yet.
2. The first operation calls `filesystem()`, which builds the disk once: it checks the required
   settings and the optional package, then builds a Laravel filesystem (`Storage::build()` for the
   drivers Laravel ships, a wrapped Flysystem adapter for the others).
3. The operation runs against that filesystem, under the folder set with `setFolder()` if any.

## Why one implementation?

Until 2026-10 each disk was meant to implement every operation itself. Twelve never did, and the two
that tried failed to load. Every store here already has a Flysystem adapter (or, for Box, one written
here), and Laravel's filesystem gives them one API, so the operations belong in one place and a disk
is only the code that builds its filesystem. A behaviour fixed once is fixed for all 25 disks, and a
new disk is a class with one method.

The S3-compatible stores are the same idea one level down: they differ in nothing but endpoint and
defaults, so a provider is a few lines, and anything in its config wins over those defaults.

## Why build the filesystem lazily?

Creating a service is cheap and offline: it needs neither credentials nor the disk's optional
package. That keeps `MultiStorage` resolvable from the container in any environment, and means the
error for a missing setting or package appears at the operation that needs it, naming exactly what
to set or install.

---

[← Docs index](../README.md#documentation)
