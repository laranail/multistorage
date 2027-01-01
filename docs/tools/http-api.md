# HTTP API

A JSON API for browsers and API clients. It is off until you turn it on. See the [Documentation index](../../README.md#documentation).

## Enable

```dotenv
LARANAIL_MULTISTORAGE_HTTP=true
```

The routes use `['web', 'auth', 'throttle:600,1']`. For a token API set `http.upload_middleware` and `http.download_middleware` to something like `['api', 'auth:sanctum', 'throttle:600,1']`.

## Grants

A client cannot choose its own limits. Your application authorises the user, then issues a grant: the profile, encrypted, bound to the user and expiring.

```php
use Simtabi\Laranail\MultiStorage\Support\SealedToken;

return ['token' => app(SealedToken::class)->grant($profile, $request->user()->id)];
```

A grant issued without a user id can be used by anyone who holds it. A grant can start any number of uploads until it expires.

## Routes

All under `laranail/multistorage`, named `laranail-multistorage.*`.

| Request | Body | Returns |
|---|---|---|
| `POST uploads` | multipart: `token`, `file`, `sha256`? | 201, the stored file |
| `POST uploads/direct` | `token`, `name`, `size`, `type` | 201, `upload`, `partSize`, `parts`, `concurrency` |
| `POST uploads/direct/sign` | `token` (the upload), `parts[]` (1 to 100) | `urls` by part number |
| `POST uploads/direct/parts` | `token` | `parts` already stored |
| `POST uploads/batch` | `token`, `files[]` (up to `uploads.batch`) | `{stored: [...], refused: [{name, reason, message}]}` |
| `POST uploads/chunked` | `token`, `name`, `size`, `type` | 201 `{upload, chunkSize, chunks, concurrency}` |
| `POST uploads/chunked/chunk` | `token`, `number`, `chunk` (multipart form) | 204 |
| `POST uploads/chunked/status` | `token` | `{received: [1, 2], done: false}` |
| `POST uploads/chunked/complete` | `token` | the stored file, or 202 as below |
| `POST uploads/chunked/abort` | `token` | 204 |
| `POST uploads/direct/complete` | `token` | the stored file, or 202 `{status: "verifying"}` for a queued profile: ask again |
| `POST uploads/direct/abort` | `token` | 204 |
| `GET downloads/{token}` | | the file, with range support |

Send each part with `PUT` to its URL, then call `complete`. Refusals answer `{ "message", "reason" }` with 403, 404, 409, 413 or 422.

---

[← Docs index](../../README.md#documentation)
