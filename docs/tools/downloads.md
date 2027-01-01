# Downloads

`Downloader` serves a stored file from any disk with safe headers, ranges and expiring links. See the [Documentation index](../../README.md#documentation).

## Usage

```php
use Simtabi\Laranail\MultiStorage\Downloads\Downloader;

Gate::authorize('view', $invoice);   // the downloader does not decide who may read

return app(Downloader::class)
    ->from('amazon_s3')
    ->within("users/{$invoice->user_id}")
    ->file($invoice->filename)
    ->as('invoice.pdf')
    ->inline()
    ->response($request);
```

| Method | Result |
|---|---|
| `response($request)` | Streamed response: one byte range, `If-Range`, `ETag`, `HEAD` |
| `temporaryUrl($seconds)` / `redirect($seconds)` | A signed URL from the store, for disks that sign one |
| `link($seconds, $userId)` | An expiring link through your application; needs the [HTTP API](http-api.md) |

`within()` confines `file()` to a folder. Paths with `..`, backslashes, control characters or hidden segments are refused. `inline()` applies only to images (not SVG), PDF, plain text, audio and video; everything else is sent as an attachment with `nosniff` and a restrictive content security policy.

A range from a disk that cannot seek is read and discarded up to its start. The S3 disks ask the store for the range. For large public traffic prefer `redirect()`.

---

[← Docs index](../../README.md#documentation)
