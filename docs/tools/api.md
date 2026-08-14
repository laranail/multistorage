# Storage API

The `MultiStorageInterface` service — obtained from `MultiStorage::getService()` — with a fluent method per
storage operation. See the [Documentation index](../../README.md#documentation).

## Obtaining a service

```php
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$storage = (new MultiStorage(MultiStorageDiskEnum::WASABI))->getService();
// or via the facade:
use Simtabi\Laranail\MultiStorage\Facades\MultiStorageFacade as Storage;
$storage = Storage::getService();
```

Passing no disk uses `multistorage.services.default`.

## Methods

| Method | Returns | Purpose |
|--------|---------|---------|
| `setDisk(MultiStorageDiskEnum $disk)` | `static` | Switch the active disk. |
| `setFolder(string $folder)` / `getFolder()` | `static` / `?string` | Set/get the working folder. |
| `getRootFolderName()` | `?string` | The configured `root_folder_name`. |
| `upload(string $path, mixed $content)` | `static` | Upload content to `$path`. |
| `update(string $path, mixed $content)` | `static` | Overwrite content at `$path`. |
| `delete(string $path)` | `static` | Delete `$path`. |
| `rename(string $from, string $to)` | `static` | Rename within the disk. |
| `copy(string $from, string $to)` | `static` | Copy within the disk. |
| `move(string $from, string $to)` | `static` | Move within the disk. |
| `retrieve(string $path)` | `static` | Fetch contents of `$path`. |
| `exists(string $path)` | `bool` | Whether `$path` exists. |
| `fetchFileInfo(string $path)` | `array` | Metadata for `$path`. |

## Example

```php
$storage
    ->setFolder('uploads')
    ->upload('avatar.png', file_get_contents($tmp));

$storage->exists('uploads/avatar.png');   // true
$info = $storage->fetchFileInfo('uploads/avatar.png');
$storage->delete('uploads/avatar.png');
```

---

[← Docs index](../../README.md#documentation)
