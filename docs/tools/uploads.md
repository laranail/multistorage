# Uploads

Two fluent services accept files under an upload profile: `Uploader` through your application to any disk, and `DirectUpload` for S3 multipart uploads whose bytes go straight to the bucket. See the [Documentation index](../../README.md#documentation).

## Upload profiles

A profile says what one upload may be. It is immutable, starts from `laranail.multistorage.uploads.defaults`, and is validated on every change.

```php
use Simtabi\Laranail\MimeTypes\Enum\MimeType;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$profile = UploadProfile::make()
    ->disk(MultiStorageDiskEnum::AMAZON_S3)
    ->folder("users/{$user->id}")
    ->allowedMimeTypes([MimeType::IMAGE_JPEG->value, MimeType::IMAGE_PNG->value, MimeType::APPLICATION_PDF->value])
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
| `queued()` | off | Verify direct uploads in a [queued job](#queued-verification) |
| `withChecksum()` | off | SHA-256 of the stored file |
| `maxFiles()` | 20 | Files one grant may have accepted, 1 to 1000, or `null` for no limit |

`fromArray()` and `toArray()` round-trip every setting, so an application can keep profiles its administrators edit.

## What is checked

- The type is read from the file's bytes. A `type/*` wildcard never matches SVG, HTML, XML or JavaScript.
- Stored names are generated. The client filename is cleaned and returned as metadata only.
- A direct upload must also be the type it was declared as, because the store serves it with that type.
- Part sizes are checked before a direct upload is assembled, and a file that fails any check afterwards is deleted.

Type detection is not a malware scan. A zip, PDF or office file can be valid and hostile; bind a scanner if that matters.

## Where direct uploads wait

Parts are assembled under `.pending/` (below the disk's `root`) and the file moves to its own key only after every check passed. A file that fails a check is deleted. If the scanner or the store fails, the object stays under `.pending/`: the client can retry, `abort()` removes it, and the [lifecycle rule](../recipes/upload-directly-to-s3.md) expires it. Never make that prefix public.

Checks run inside the `complete` request unless the profile is [queued](#queued-verification). With a checksum or scanner the whole file is downloaded there.

A signed part URL does not fix the part's size. Sizes are checked at `complete`, so a client that never completes can store more than `maxSize` until the lifecycle rule removes it. A grant may have only `maxFiles` uploads unfinished at once.

## Queued verification

```php
$profile = UploadProfile::make()->disk(MultiStorageDiskEnum::AMAZON_S3)->withChecksum()->queued();
```

`complete` then starts a `VerifyUpload` job and answers `202` with `{"status": "verifying"}` until the job finishes; the next ask returns the file or the refusal. The [JavaScript uploader](javascript.md) waits by itself. Headless code calls `DirectUpload::finish()`, which returns `null` while verifying.

A queue worker takes the work off the request. If none picks a job up within 60 seconds (`uploads.verify.fallback_after`), or the cache store cannot be seen by another process (`array`, `null`), the request checks the file itself and logs a warning. With several servers, use a cache store they share, as Laravel's default `database` store is. Set the connection's `retry_after` above `uploads.verify.timeout` (900 seconds). `UploadCompleted` is then raised from the worker. This applies to direct and chunked uploads; server uploads are checked in their request.

## Chunked uploads

For disks without multipart (SFTP, Dropbox, local and the rest), or servers with a small request limit. The client sends small pieces through your application and can resume after a dropped connection or reload.

```php
$chunked = app(ChunkedUpload::class);

$ticket = $chunked->create($grant, $name, $size, $type, $userId);   // chunkSize, chunks
$chunked->put($ticket['upload'], 1, $piece, $userId);               // any order, repeatable
$chunked->received($ticket['upload'], $userId);                     // what has arrived
$file = $chunked->complete($ticket['upload'], $userId);             // or finish() for a queued profile
```

The pieces wait on the destination disk, under `.multistorage-chunks/`, so several servers need no extra setup. Set `LARANAIL_MULTISTORAGE_CHUNK_DISK` to a Laravel disk to keep them elsewhere. `complete` joins them and runs the same checks as a server upload. Each piece must be exactly the expected size, so an upload never holds more than it declared. `chunkSize()` is 2 MiB by default; keep it within PHP's `upload_max_filesize`. The join uses local temporary space as large as the file.

## Several files at once

```php
['stored' => $stored, 'refused' => $refused] = $uploader->using($profile)->storeMany($request->file('files'));
```

One refused file does not stop the others. In the browser use [`addAll()`](javascript.md), which works in every mode.

## File limit

The server counts accepted files per grant in the default cache, so the cache must be shared by every server and must outlive a request: `array` and `null` enforce nothing across requests. Removing a file from the form does not free its place. Headless server uploads are counted only when you give an id: `$uploader->using($profile)->under($id)`.

## Virus scanning

```dotenv
LARANAIL_MULTISTORAGE_CLAMAV=tcp://127.0.0.1:3310
```

Every upload is then streamed to [ClamAV](https://docs.clamav.net/)'s daemon; `unix:///var/run/clamav/clamd.ctl` works too. An infected file is refused with reason `malware`. A scanner that cannot be reached or cannot finish also refuses the upload, with a `MultiStorageException`.

In `clamd.conf`, set `StreamMaxLength` to at least your `maxSize`, and set `AlertExceedsMax yes`. Without it, ClamAV reports a file or archive over its scan limits as clean.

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
| `Contracts\FileScanner` | Before acceptance, with the whole file. A direct upload is downloaded to be scanned. Your own binding replaces the ClamAV one |

Refusals throw `Exceptions\UploadRejected` with a `reason` and an HTTP `status`.

---

[← Docs index](../../README.md#documentation)
