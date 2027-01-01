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

Nothing to set up: the package adds `laranail::multistorage.prune-uploads` to Laravel's scheduler, daily, so it runs wherever `php artisan schedule:run` already does. Turn it off with `LARANAIL_MULTISTORAGE_PRUNE=false`.

It removes chunked uploads nobody touched for 48 hours (longer if the upload `ttl` is), and on S3 disks the unfinished multipart uploads and objects under `.pending/`. It looks on the default disk and every disk an upload has gone to, and touches nothing else. Run it by hand with `--hours` and `--disk`.

---

[← Docs index](../../README.md#documentation)
