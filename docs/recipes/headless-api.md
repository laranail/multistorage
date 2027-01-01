# Upload from an API client

Use the JSON routes from a mobile app, another service or a script, with token authentication instead of a browser session.

## Set up

```dotenv
LARANAIL_MULTISTORAGE_HTTP=true
```

```php
// config/laranail/multistorage.php
'http' => [
    'enabled'             => env('LARANAIL_MULTISTORAGE_HTTP', false),
    'prefix'              => 'laranail/multistorage',
    'upload_middleware'   => ['api', 'auth:sanctum', 'throttle:600,1'],
    'download_middleware' => ['api', 'auth:sanctum', 'throttle:120,1'],
],
```

Add one route of your own that authorises the user and returns a grant:

```php
Route::middleware('auth:sanctum')->post('upload-grants', fn (Request $request) => [
    'token' => app(SealedToken::class)->grant(
        UploadProfile::make()->folder("users/{$request->user()->id}"),
        $request->user()->id,
    ),
]);
```

## One file in one request

```bash
curl -H "Authorization: Bearer $API_TOKEN" -H 'Accept: application/json' \
    -F token="$GRANT" -F file=@report.pdf -F sha256="$(shasum -a 256 report.pdf | cut -d' ' -f1)" \
    https://example.test/laranail/multistorage/uploads
```

## In chunks

```bash
BASE=https://example.test/laranail/multistorage
AUTH=(-H "Authorization: Bearer $API_TOKEN" -H 'Accept: application/json')

curl "${AUTH[@]}" -d token="$GRANT" -d name=video.mp4 -d size=5000000 -d type=video/mp4 $BASE/uploads/chunked
# 201 {"upload":"…","chunkSize":2097152,"chunks":3,"concurrency":4}

UPLOAD=…                              # "upload" from the answer above
split -b 2097152 video.mp4 part-
n=1
for piece in part-*; do
    curl "${AUTH[@]}" -F token="$UPLOAD" -F number=$n -F chunk=@$piece $BASE/uploads/chunked/chunk
    n=$((n+1))
done

curl "${AUTH[@]}" -d token="$UPLOAD" $BASE/uploads/chunked/complete
```

After a dropped connection, ask what arrived and send only the rest:

```bash
curl "${AUTH[@]}" -d token="$UPLOAD" $BASE/uploads/chunked/status
# {"received":[1,2],"done":false}
```

## Handle the answers

| Status | Meaning | What to do |
|---|---|---|
| 200, 201 | Stored | Save the `path` |
| 202 | A queued profile is still checking | Wait `retryAfter` seconds and call `complete` again |
| 403 | `token`, `expired` or `files` | Get a new grant, or stop |
| 409 | `incomplete`, `busy` or `gone` | Send what is missing, wait, or start again |
| 413 | `size` | Do not retry |
| 422 | The file was refused | Do not retry; show `message` |
| 429 | Rate limit | Back off |
| 503 | `unavailable`, a check could not run | Call `complete` again |

---

[← Docs index](../../README.md#documentation)
