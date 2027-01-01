# Process images after upload

Make thumbnails and remove location data with Laravel's image class, after the file has passed its checks.

The package does not crop or resize. A recent Laravel 13 has `Illuminate\Support\Facades\Image`, which needs Intervention Image:

```bash
composer require intervention/image:^4.2
```

## A thumbnail

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Image;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;

Event::listen(UploadCompleted::class, function (UploadCompleted $event): void {
    if (! str_starts_with($event->file->mime, 'image/')) {
        return;
    }

    Image::fromStorage($event->file->path, 'local')   // your Laravel disk
        ->orient()
        ->cover(400, 400)
        ->toWebp()
        ->store('thumbnails', 'public');
});
```

`fromStorage()` takes a Laravel filesystem disk, not a multistorage disk name. For an S3 or other package disk, read the bytes through the service and use `Image::fromBytes()`:

```php
$bytes = app(MultiStorage::class)->disk($event->file->disk)->filesystem()->get($event->file->path);

Image::fromBytes((string) $bytes)->scale(width: 1600)->toWebp()->store('previews', 'public');
```

## Do it in a queued job

Image work is slow and uses memory. Dispatch a job from the listener, and keep `maxImagePixels()` on the profile at what your workers can decode.

```php
Event::listen(UploadCompleted::class, fn (UploadCompleted $event) => MakeThumbnail::dispatch($event->file->toArray()));
```

## Location data

Uploads are stored as sent, so a photo keeps its EXIF data, including GPS position. To drop it, write the JPEG again with the GD driver, which does not carry metadata over:

```php
if ($event->file->mime === 'image/jpeg') {
    Image::fromStorage($event->file->path, 'local')
        ->usingGd()
        ->orient()          // apply the camera rotation before it is lost
        ->toJpg()
        ->storeAs($event->file->path, null, 'local');
}
```

The rewritten file has a different size and checksum from the ones in `StoredFile`, so record them again if you keep them.

## What to leave alone

- The package's `withCompression()` and TinyPNG apply to the disk services' `upload()`, not to `Uploader`, `ChunkedUpload` or `DirectUpload`. Compress in the listener.
- SVG is refused by default. If you allow it, sanitise it yourself before showing it.

---

[← Docs index](../../README.md#documentation)
