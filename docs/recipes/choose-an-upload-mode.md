# Choose an upload mode

Four ways to upload, when each fits, and a working call for each.

## Which mode

| Mode | Bytes go | Disks | Resumes | Use it when |
|---|---|---|---|---|
| Server | Through your application, one request | All | No | Files fit within your request limits |
| Chunked | Through your application, many requests | All | Yes | Large files on SFTP, Dropbox, local and the like, or a small `upload_max_filesize` |
| Direct | Browser to bucket | S3 and compatible | Yes | Large files on object storage |
| Batch | Any of the above, several files | All | Per mode | A folder or a multiple file field |

Any direct or chunked upload can also be [queued](../tools/uploads.md#queued-verification), so its checks do not run in the request.

## One grant for all of them

```php
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

$profile = UploadProfile::make()
    ->disk(MultiStorageDiskEnum::AMAZON_S3)
    ->folder("users/{$request->user()->id}")
    ->allowedMimeTypes(['application/pdf', 'image/*'])
    ->maxSize(2 * 1024 ** 3)
    ->maxFiles(10);

$token = app(SealedToken::class)->grant($profile, $request->user()->id);
```

The grant is the only thing the browser receives. It cannot be edited, and it works only for that user until it expires.

## Browser

```js
import { Uploader } from '/vendor/laranail/multistorage/assets/js/uploader.js';

const base = '/laranail/multistorage';

const direct = new Uploader(base).grant(token);
const chunked = new Uploader(base).grant(token).chunked();
const server = new Uploader(base).grant(token).server();

const upload = direct.add(file);

upload
    .on('progress', ({ percent }) => (bar.value = percent))
    .on('verifying', () => (status.textContent = 'Checking…'))
    .on('error', (error) => (status.textContent = `${error.reason}: ${error.message}`));

pauseButton.onclick = () => upload.pause();
resumeButton.onclick = () => upload.resume();
cancelButton.onclick = () => upload.cancel();

const stored = await upload.start();   // { disk, path, name, size, mime, checksum }
```

## Blade component

```blade
<x-laranail-multistorage::uploader :profile="$profile" name="documents" multiple :max-files="5" mode="chunked">
    Drop your contracts here
</x-laranail-multistorage::uploader>
```

## From PHP, without a browser

```php
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;

// An artisan command importing files from disk.
$uploader = app(Uploader::class)->using($profile)->forUser($userId);

['stored' => $stored, 'refused' => $refused] = $uploader->storeMany(glob(storage_path('import/*')));

foreach ($refused as $file) {
    $this->warn("{$file['name']}: {$file['reason']}");
}
```

---

[← Docs index](../../README.md#documentation)
