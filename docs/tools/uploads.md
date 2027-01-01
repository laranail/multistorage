# Uploads

Two fluent services accept files under an upload profile: `Uploader` through your application to any disk, and `DirectUpload` for S3 multipart uploads whose bytes go straight to the bucket. See the [Documentation index](../../README.md#documentation).

## Upload profiles

A profile says what one upload may be. It is immutable, starts from `laranail.multistorage.uploads.defaults`, and is validated on every change.

```php
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$profile = UploadProfile::make()
    ->disk(MultiStorageDiskEnum::AMAZON_S3)
    ->folder("users/{$user->id}")
    ->allowedMimeTypes(['image/jpeg', 'image/png', 'application/pdf'])
    ->maxSize(2 * 1024 ** 3)
    ->withChecksum();
```

| Method | Default | Rule |
|---|---|---|
| `disk()` | `services.default` | A `MultiStorageDiskEnum` case |
| `folder()` | `uploads` | No traversal or hidden segments |
| `allowedMimeTypes()` | Images, PDF, text, CSV, zip, office, video, audio | Exact or `type/*`, never empty |
| `blockedExtensions()` | Server scripts, executables, HTML, SVG, JavaScript | Checked on every dotted segment |
| `minSize()` / `maxSize()` | 1 byte / 100 MiB | |
| `partSize()` | 10 MiB | 5 MiB to 5 GiB; raised when a file would need over 10,000 parts |
| `concurrency()` | 4 | 1 to 16 |
| `urlTtl()` / `ttl()` | 15 minutes / 24 hours | Signed URL and token lifetimes |
| `maxImagePixels()` | 50,000,000 | JPEG, PNG, GIF, WebP |
| `visibility()` | `private` | Server uploads only; direct uploads are private |
| `withChecksum()` | off | SHA-256 of the stored file |

`fromArray()` and `toArray()` round-trip every setting, so an application can keep profiles its administrators edit.

## What is checked

- The type is read from the file's bytes. A `type/*` wildcard never matches SVG, HTML, XML or JavaScript.
- Stored names are generated. The client filename is cleaned and returned as metadata only.
- A direct upload must also be the type it was declared as, because the store serves it with that type.
- Part sizes are checked before a direct upload is assembled, and a file that fails any check afterwards is deleted.

Type detection is not a malware scan. A zip, PDF or office file can be valid and hostile; bind a scanner if that matters.

## Through the application

```php
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;

$file = app(Uploader::class)
    ->using($profile)
    ->forUser($request->user()->id)
    ->expectSha256($request->input('sha256'))   // optional
    ->store($request->file('document'));        // or a local path

$file->path;  // users/5/0b1e….pdf
```

PHP's `upload_max_filesize` and `post_max_size` limit this route before the profile does.

## Direct to S3

`DirectUpload` has `create()`, `sign()`, `parts()`, `complete()` and `abort()`, for the fifteen S3-compatible disks. The [HTTP API](http-api.md) and the [JavaScript clients](javascript.md) wrap it; call it directly from your own controllers or commands if you prefer.

## Hooks

| Bind or listen | When |
|---|---|
| `Events\UploadCompleted` | A file passed every check. Attach it to your records here, idempotently |
| `Contracts\UploadQuota` | Before an upload starts and before it is accepted. Concurrent uploads are each checked alone |
| `Contracts\FileScanner` | Before acceptance, with the whole file. A direct upload is downloaded to be scanned |

Refusals throw `Exceptions\UploadRejected` with a `reason` and an HTTP `status`.

---

[← Docs index](../../README.md#documentation)
