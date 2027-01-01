# Limit and scan uploads

Add a storage quota, a scanner of your own, and alerts for what gets refused.

## A storage quota

```php
use Simtabi\Laranail\MultiStorage\Contracts\UploadQuota;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

final class PlanQuota implements UploadQuota
{
    public function check(?string $userId, int $bytes): void
    {
        $used = (int) Document::where('user_id', $userId)->sum('size');

        if ($used + $bytes > 5 * 1024 ** 3) {
            throw new UploadRejected('quota', 'Your storage is full.', 403);
        }
    }
}

// AppServiceProvider::register()
$this->app->bind(UploadQuota::class, PlanQuota::class);
```

It is called before an upload starts and again before the file is accepted. Two uploads finishing at the same moment are each checked alone, so enforce a hard limit in your records too.

## Your own scanner

```php
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

final class CloudScanner implements FileScanner
{
    public function __construct(private ScanClient $client) {}

    public function scan($stream): void
    {
        if ($this->client->isInfected($stream)) {
            throw new UploadRejected('malware', 'The file was refused by the virus scanner.');
        }
    }
}

$this->app->bind(FileScanner::class, CloudScanner::class);
```

Let an unreachable scanner throw. An exception that is not `UploadRejected` refuses the upload without discarding a direct or chunked one, so it can be completed again. For ClamAV you only need the [setting](../tools/uploads.md#virus-scanning).

## Watch refusals

```php
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;

Event::listen(UploadRefused::class, function (UploadRefused $event): void {
    Log::warning('Upload refused', ['reason' => $event->reason, 'user' => $event->userId]);
});
```

```dotenv
LARANAIL_MULTISTORAGE_ALERT_MAIL=security@example.test
```

---

[← Docs index](../../README.md#documentation)
