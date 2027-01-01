# Storage API

The `MultiStorageInterface` service — obtained from `MultiStorage::getService()` — with a fluent method per
storage operation. See the [Documentation index](../../README.md#documentation).

## Obtaining a service

```php
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;

$storage = (new MultiStorage(MultiStorageDiskEnum::WASABI))->getService();

// The configured default disk (services.default), from the container:
$storage = app(MultiStorageInterface::class);

// Another disk, by enum or by value:
$backup = app(MultiStorage::class)->disk('cloudflare_r2');
```

Passing no disk uses `laranail.multistorage.services.default`. The [Disks](disks.md) page lists every
disk and its settings.

## Methods

Every disk shares one implementation of these, so they behave the same on all of them.

| Method | Returns | Purpose |
|--------|---------|---------|
| `setFolder(?string $folder = null)` / `getFolder()` | `static` / `?string` | Prefix every path with a folder; no argument uses `root_folder_name`. Unset by default. With a folder set, a `..` segment is refused. |
| `upload(string $path, mixed $content)` | `static` | Write a string, a stream, or a file (`UploadedFile`, `SplFileInfo`). |
| `update(string $path, mixed $content)` | `static` | Overwrite `$path`. |
| `retrieve(string $path)` | `?string` | The contents, or `null` when the file does not exist. |
| `exists(string $path)` | `bool` | Whether `$path` exists. |
| `delete(string $path)` | `static` | Delete `$path`; a missing file is not an error. |
| `copy(string $from, string $to)` / `move()` / `rename()` | `static` | Within the disk. |
| `copyTo(MultiStorageInterface $disk, string $from, ?string $to = null)` | `static` | To another disk, streamed. |
| `moveTo(MultiStorageInterface $disk, string $from, ?string $to = null)` | `static` | To another disk, then delete here. |
| `url(string $path)` | `string` | The public URL, where the disk has one. |
| `temporaryUrl(string $path, DateTimeInterface $expires)` | `string` | A signed URL, where the disk supports it (S3-compatible; a local disk with `serve` on). |
| `fetchFileInfo(string $path)` | `array` | `size`, `last_modified`, `mimetype`, and `exif` for JPEG/TIFF; `[]` when missing. |
| `withCompression(bool $on = true)` | `static` | Compress images through TinyPNG before writing. |
| `filesystem()` | `Filesystem` | The underlying Laravel filesystem, for anything not wrapped here. |

A write that fails throws `MultiStorageException`. Paths are relative to the folder, if one is set.

## Example

```php
$storage
    ->setFolder('uploads')
    ->upload('avatar.png', $request->file('avatar'));   // stored at uploads/avatar.png

$storage->exists('avatar.png');                        // true
$info = $storage->fetchFileInfo('avatar.png');

$storage->copyTo(app(MultiStorage::class)->disk('cloudflare_r2'), 'avatar.png');
$storage->delete('avatar.png');
```

## Image compression

`withCompression()` sends PNG, JPEG, WebP and AVIF content through the bound `ImageCompressor` before
it is written; other content is written unchanged. The default compressor is TinyPNG, keyed by
`tinify_key`. Bind your own `Simtabi\Laranail\MultiStorage\Contracts\ImageCompressor` to use another.

## Errors

Every operation raises `Exceptions\MultiStorageException`. A failure from the disk itself is a `FileOperationFailed`, with the disk's exception as `getPrevious()`. It also implements Flysystem's `FilesystemException`; code catching a narrower Flysystem class such as `UnableToReadFile` should catch `FileOperationFailed` instead.

---

[← Docs index](../../README.md#documentation)
