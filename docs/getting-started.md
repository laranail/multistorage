# Getting started

Upload and delete a file across any configured cloud disk. See the
[Documentation index](../README.md#documentation).

## 1. Install + configure

```bash
composer require laranail/multistorage
php artisan vendor:publish --provider="Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider"
```

Set the credentials for your chosen disk in `config/laranail/multistorage.php` — see [Installation](installation.md)
and [Configuration](configuration.md).

## 2. Pick a disk + upload

```php
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$storage = (new MultiStorage(MultiStorageDiskEnum::WASABI))->getService();

$storage->setFolder('uploads')->upload('avatar.png', file_get_contents($tmpPath));
```

## 3. Check + delete

```php
if ($storage->exists('uploads/avatar.png')) {
    $storage->delete('uploads/avatar.png');
}
```

Switch disks any time with `MultiStorageDiskEnum` (Cloudflare R2, S3, Backblaze, DigitalOcean, Dropbox, …).

## Next steps

- [Storage API](tools/api.md) — upload/update/delete/rename/copy/move/retrieve/exists/fetchFileInfo.
- [Configuration](configuration.md) — per-disk credentials + image compression.

---

[← Docs index](../README.md#documentation)
