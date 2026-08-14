# Architecture

How a disk is selected and an operation is dispatched. See the [Documentation index](../README.md#documentation).

## The moving parts

- **`MultiStorage`** — the entry point. Constructed with an optional `MultiStorageDiskEnum`; `getService()`
  returns the concrete service for that disk (or the configured default).
- **`MultiStorageDiskEnum`** — the enum of supported disks (Local, Cloudflare R2, Contabo, Backblaze B2,
  iDrive E2, Storj, Wasabi, Amazon S3, Google Drive, Box, OneDrive, Dropbox, Bunny, DigitalOcean Spaces).
- **`MultiStorageInterface`** — the operation contract (upload/update/delete/rename/copy/move/retrieve/
  exists/fetchFileInfo + folder/disk setters). See [Storage API](tools/api.md).
- **`MultiStorageServiceTemplate`** + `Services/Disks/*` — the base implementation and per-disk services.
- **`ServiceConfigTrait`** — resolves each disk's `config` block from `config('multistorage.*')`.
- **`FileSecurityUtility`** — path/type safety helpers applied to operations.

## Flow

1. `new MultiStorage($disk)->getService()` resolves the disk's service via the config.
2. Fluent calls (`setFolder()->upload()`) run against that disk's underlying filesystem.
3. Paths are prefixed with `root_folder_name`; remote vs local paths are distinguished by `isPathRemote()`.

---

[← Docs index](../README.md#documentation)
