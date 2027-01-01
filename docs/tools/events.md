# Events, alerts and cleanup

What the package raises, what it mails, which work it queues and how to remove abandoned uploads.

## Events

| Event | Raised when | Carries |
|---|---|---|
| `UploadStarted` | A direct or chunked upload is opened | `disk`, `name`, `size`, `userId` |
| `UploadCompleted` | A file passed every check and is stored | `file`, `userId` |
| `UploadRefused` | A rule refuses an upload | `reason`, `message`, `name`, `userId` |
| `UploadAborted` | A direct or chunked upload is cancelled | `name`, `userId` |

All are in `Simtabi\Laranail\MultiStorage\Events`. `name` is what the client sent, so escape it wherever you show it. A retried `complete` can raise `UploadCompleted` again, so listeners must be idempotent on the path.

```php
Event::listen(UploadCompleted::class, function (UploadCompleted $event): void {
    Document::firstOrCreate(['path' => $event->file->path], ['name' => $event->file->name, 'user_id' => $event->userId]);
});
```

## Notifying your users

The package does not know your user model, so notify from a listener. Make it queued if it is slow.

```php
Event::listen(UploadCompleted::class, function (UploadCompleted $event): void {
    User::find($event->userId)?->notify(new FileReady($event->file->name));
});
```

## Security alerts

Set `LARANAIL_MULTISTORAGE_ALERT_MAIL` to have refusals mailed. By default only `malware` is (`uploads.alerts.reasons`), at most once per reason every 600 seconds (`uploads.alerts.every`), so repeated attempts cannot flood the inbox. The mail is queued. Other channels: listen to `UploadRefused`.

## Queues

| Work | When | Settings |
|---|---|---|
| `VerifyUpload` job | A [queued profile](uploads.md#queued-verification) completes | `uploads.verify.connection`, `queue`, `timeout` |
| Alert mail | A refusal matches `uploads.alerts` | your mail and default queue |

## Removing abandoned uploads

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('laranail::multistorage.prune-uploads --hours=48 --disk=amazon_s3')->daily();
```

It removes chunked uploads nobody touched for that long and, for each `--disk`, unfinished multipart uploads and objects under `.pending/`. It touches nothing else. Keep `--hours` longer than your profiles' `ttl`. A bucket lifecycle rule does the same for S3 without a schedule.

---

[← Docs index](../../README.md#documentation)
