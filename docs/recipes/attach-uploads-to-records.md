# Attach uploads to your records

Record each accepted file, and never trust a path the browser sends back.

## Record on `UploadCompleted`

```php
use Illuminate\Support\Facades\Event;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;

Event::listen(UploadCompleted::class, function (UploadCompleted $event): void {
    Document::firstOrCreate(
        ['disk' => $event->file->disk, 'path' => $event->file->path],
        [
            'user_id'  => $event->userId,
            'name'     => $event->file->name,
            'size'     => $event->file->size,
            'mime'     => $event->file->mime,
            'checksum' => $event->file->checksum,
        ],
    );
});
```

Use `firstOrCreate` on the path: a client that lost a response can complete again, and the event can be raised again.

## Accept only recorded paths

The component adds a hidden input for each stored path. Check each one belongs to this user:

```php
$request->validate([
    'documents'   => ['array', 'max:5'],
    'documents.*' => [Rule::exists('documents', 'path')->where('user_id', $request->user()->id)],
]);
```

## Let only the owner download

```php
use Simtabi\Laranail\MultiStorage\Downloads\Downloader;

public function show(Request $request, Document $document): StreamedResponse
{
    Gate::authorize('view', $document);   // the downloader does not decide who may read

    return app(Downloader::class)
        ->from($document->disk)
        ->file($document->path)
        ->as($document->name)
        ->response($request);
}
```

## Delete with the record

```php
static::deleting(function (Document $document): void {
    // The recorded path is the whole path, so delete it as it is.
    app(MultiStorage::class)->disk($document->disk)->filesystem()->delete($document->path);
});
```

---

[← Docs index](../../README.md#documentation)
