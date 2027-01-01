# Edge cases

What happens when an upload does not go to plan, and what you have to do about it.

## Files and names

| Case | What happens |
|---|---|
| Empty file | Refused, `size` (`minSize` is 1 byte) |
| Larger than `maxSize` | Refused, `size`, before bytes are stored where the size is declared |
| PHP renamed to `photo.png` | Refused, `type`: the bytes decide |
| `shell.php.txt` | Refused, `extension`: every dotted part is checked |
| A `.txt` whose lines are comma-separated | Accepted as `text/plain` |
| `.csv` that a Windows browser calls an Excel type | Accepted as `text/csv` |
| Word, Excel and PowerPoint files detected as zip | Accepted as the office type when the extension matches |
| SVG, HTML, XML, JavaScript under an `image/*` or `text/*` wildcard | Refused: wildcards never match them |
| Image with more pixels than `maxImagePixels` | Refused, `image` |
| A name with `../` or control characters | Cleaned; the stored name is generated anyway |
| Two files with the same name | Two uploads, two stored files |
| The same file added twice at once | Two uploads, each with its own ticket |

## Network and client

| Case | What happens |
|---|---|
| Connection drops during a part or chunk | Retried with backoff, 5 times by default |
| Browser goes offline | The JavaScript uploader waits for it to return |
| Page reloaded | Direct and chunked uploads resume when the same file is chosen again; server uploads start over |
| `complete` succeeds but the answer is lost | Calling it again returns the same file and uses no further place |
| Two `complete` calls at once on a chunked upload | One works; the other gets `busy` |
| Signed part URL expired | Signed again and retried |
| Upload ticket expired | `expired`; the uploader starts a new ticket on retry |
| Grant expired | `expired`; render the page again for a new grant |
| A retry after a refusal | A new upload from the first byte |
| Form submitted while files are uploading | The component stops the submit and says so |
| Cancel after the file was accepted | The stored file stays |

## Limits

| Case | What happens |
|---|---|
| Request larger than `post_max_size` | PHP or Laravel answers 413 before the package runs |
| `chunkSize` above `upload_max_filesize` | Every chunk is refused; lower `chunkSize()` |
| Too many requests | 429; the JavaScript uploader backs off |
| Session or CSRF token expired | 419, reason `csrf`; reload the page |
| More files than `maxFiles` | `files` |
| A file removed from the form | Its place in `maxFiles` is not given back |
| A direct upload never completed | Stays in the bucket until [pruning](tools/events.md#removing-abandoned-uploads) or a lifecycle rule |

## Infrastructure

| Case | What happens |
|---|---|
| No queue worker, queued profile | After 60 seconds the request checks the file and logs a warning |
| Cache store is `array` or `null`, queued profile | Checked in the request |
| Several servers with a `file` cache | File limits and queued results are per server. Use a shared store; the package cannot detect this |
| Cache flushed | File counts reset, pending queued results are lost, and pruning forgets disks until the next upload. Pass `--disk` to prune them |
| Scanner unreachable | The upload is refused with an error. Direct and chunked uploads can be completed again |
| Queued check fails unexpectedly | `unavailable` (503); the next `complete` starts it again |
| No scheduler cron | Nothing is pruned |
| Direct upload on a disk that is not S3-compatible | `MultiStorageException`; use chunked |
| Non-AWS object storage | Tested with SeaweedFS only; check your provider's multipart support |

## Reason codes

`UploadRejected` carries a stable `reason` and an HTTP `status`, and its message is safe to show.

| Reason | Status | Meaning |
|---|---|---|
| `size` | 413 or 422 | Too small, too large, or not what was declared |
| `type` | 422 | The content type is not allowed or does not match |
| `extension` | 422 | A blocked extension |
| `image` | 422 | Unreadable or too many pixels |
| `checksum` | 422 | The SHA-256 does not match |
| `transfer` | 422 | The file or chunk did not arrive whole |
| `malware` | 422 | The scanner refused it |
| `parts` | 422 | A part or chunk number outside the upload |
| `path` | 422 | A download or folder path that is not allowed |
| `files` | 403 | No places left |
| `token` | 403 | Not valid for this user or purpose |
| `expired` | 403 | The token is too old |
| `missing` | 404 | No such file to download |
| `incomplete` | 409 | Parts or chunks are missing |
| `busy` | 409 | Already being completed |
| `gone` | 409 | Cancelled, refused or no longer there |
| `unavailable` | 503 | A queued check could not run |

---

[← Docs index](../README.md#documentation)
