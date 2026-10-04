# Getting started

Upload, read and delete a file on a cloud disk. See the
[Documentation index](../README.md#documentation).

## 1. Install + configure

```bash
composer require laranail/multistorage
php artisan vendor:publish --provider="Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider"
```

Set the credentials for your chosen disk in `.env` — for Wasabi, `LARANAIL_MULTISTORAGE_WASABI_KEY`,
`_SECRET`, `_BUCKET` and `_REGION`. See [Configuration](configuration.md) and, for the settings of every
disk, [Disks](tools/disks.md).

## 2. Pick a disk + upload

```php
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$storage = (new MultiStorage(MultiStorageDiskEnum::WASABI))->getService();

$storage->setFolder('uploads')->upload('avatar.png', $request->file('avatar'));   // uploads/avatar.png
```

## 3. Read, check + delete

Paths are relative to the folder:

```php
$contents = $storage->retrieve('avatar.png');   // null if it does not exist

if ($storage->exists('avatar.png')) {
    $storage->delete('avatar.png');
}
```

Switch disks any time with `MultiStorageDiskEnum`: 25 disks, from Cloudflare R2, Backblaze B2 and
MinIO to Dropbox, Box and SFTP, all with the same methods.

## Next steps

- [Storage API](tools/api.md) — upload/update/delete/rename/copy/move/retrieve/exists/fetchFileInfo.
- [Configuration](configuration.md) — per-disk credentials + image compression.
- [Disks](tools/disks.md) — every disk and its settings.

---

[← Docs index](../README.md#documentation)
