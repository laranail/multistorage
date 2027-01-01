# JavaScript clients and Blade component

Dependency-free ES modules for uploading and downloading, and a component that uses them. See the [Documentation index](../../README.md#documentation).

## Publish

```bash
php artisan vendor:publish --tag=laranail::multistorage-assets --force
```

Publish again after upgrading the package.

## Blade component

Needs the [HTTP API](http-api.md).

```blade
<x-laranail-multistorage::uploader :profile="$profile" name="attachment" multiple :max-files="5">
    Drop your receipts here
</x-laranail-multistorage::uploader>
```

Each verified file adds a hidden input holding its storage path. Treat a submitted path as untrusted: accept only paths you recorded from `UploadCompleted` for that user. `mode="server"` uploads through the application for disks without multipart. `endpoint` and `nonce` are optional. It emits `laranail-multistorage:uploaded`, `:failed` and `:removed`. With `multiple`, `max-files` is also enforced by the server; a single-file field keeps the profile's `maxFiles`. Markup added after page load needs `mount(element)` from `component.js`.

## Uploader

```js
import { Uploader } from '/vendor/laranail/multistorage/assets/js/uploader.js';

const uploader = new Uploader('/laranail/multistorage')
    .grant(token)
    .headers({ Authorization: `Bearer ${apiToken}` })   // for token APIs; CSRF is read from the meta tag
    .concurrency(4)
    .retries(5);

const upload = uploader.add(file)
    .on('progress', ({ percent }) => {})
    .on('state', (state) => {});   // uploading, paused, done, failed, cancelled

const stored = await upload.start();   // stays pending across upload.pause() and upload.resume()
```

It retries network errors, 429, 5xx and expired signatures with backoff, waits while offline, and resumes after a reload by sending only the missing parts. The resume ticket is kept in `localStorage`; use `.storage(null)` to keep none. `.server()` switches to the single-request route, which is not retried and cannot resume. Set `.scope()` when the same file may be sent to different places, so a resume never picks up the other one's ticket.

## Downloader

```js
import { Downloader } from '/vendor/laranail/multistorage/assets/js/downloader.js';

await new Downloader(url).onProgress(({ loaded, total }) => {}).expectSha256(hash).save('report.pdf');
```

`blob()` returns the data, `toWritable(stream)` streams to a File System Access handle without holding the file in memory, and `cancel()` stops it. A dropped connection resumes from the last byte if the file is unchanged. Compressed responses cannot resume.

## Chunked mode

`uploader.chunked()` sends pieces through your application, for any disk. It resumes after a reload like direct mode, and the component takes `mode="chunked"`.

## Batches

```js
const batch = new Uploader('/laranail/multistorage').grant(token).addAll(input.files);
batch.on('progress', ({ percent }) => (bar.value = percent));

const { stored, failed } = await batch.start({ parallel: 3 });   // failed: [{ file, error }]
```

`batch.pause()`, `resume()` and `cancel()` apply to every file. Other events get the upload as a second argument.

## Uppy

Use [Uppy](https://uppy.io) 6 as the interface and this package to upload. Publish the assets, install Uppy in your application, and add the adapter.

```js
import Uppy from '@uppy/core';
import Dashboard from '@uppy/dashboard';
import { Uploader } from './vendor/laranail/multistorage/assets/js/uploader.js';
import { useMultistorage } from './vendor/laranail/multistorage/assets/js/uppy.js';

const uppy = new Uppy({ restrictions: { maxNumberOfFiles: 5 } }).use(Dashboard, { inline: true, target: '#files' });

useMultistorage(uppy, new Uploader('/laranail/multistorage').grant(token));

uppy.on('upload-success', (file, response) => console.log(response.body.path));
```

`token` is a grant: `app(SealedToken::class)->grant($profile, auth()->id())`. The server enforces the profile whatever Uppy's restrictions say. Add `.chunked()` for disks without multipart; pause, resume, retry and remove work from the Dashboard. `{ parallel: 3 }` is the third argument.

Do not also add `@uppy/aws-s3`. It creates and completes the upload in the bucket from the browser, which would skip the checks made before a file is accepted. Files picked from remote providers (Companion) are not supported.

### With `@uppy/xhr-upload`

For plain uploads through the application, Uppy's own plugin can post to the upload route:

```js
uppy.setMeta({ token });
uppy.use(XHRUpload, {
    endpoint: '/laranail/multistorage/uploads',
    fieldName: 'file',
    allowedMetaFields: ['token'],
    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json' },
});
```

---

[← Docs index](../../README.md#documentation)
