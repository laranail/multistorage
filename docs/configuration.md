# Configuration

Every key in `config/laranail/multistorage.php` (published from the package's `config/multistorage.php`). See the
[Documentation index](../README.md#documentation).

The package reads its configuration at `laranail.multistorage`. A config still kept under the bare
`multistorage` key (a `config/multistorage.php` published before 2026-10) is honoured as a deprecated
fallback: when it sets `services`, the whole bare block is used, and the first read in each process
raises one `E_USER_DEPRECATED` naming `laranail.multistorage`. Republish with
`php artisan vendor:publish --tag=laranail::multistorage-config` and delete the old file. The bare key
stops being read in the next minor after 0.1.

## Keys

| Key | Purpose |
|-----|---------|
| `tinify_key` | [TinyPNG](https://tinypng.com/) API key for `withCompression()` (`LARANAIL_MULTISTORAGE_TINIFY_KEY`, falling back to `TINIFY_API_KEY`). |
| `root_folder_name` | The folder `setFolder()` uses when called without one (`LARANAIL_MULTISTORAGE_ROOT_FOLDER`, falling back to `KABATI_FOLDER`; default `kabati`). Paths are not prefixed unless `setFolder()` is called. |
| `services.default` | The disk used when none is passed (`LARANAIL_MULTISTORAGE_DEFAULT`, default `local`). |
| `services.all.<disk>` | Per-disk entry: `name`, `url`, and a `config` block of settings. |
| `use_path_style_endpoint` | Read by `ServiceConfigTrait::isUsePathStyleEndpoint()`. Each disk's own `use_path_style_endpoint` setting is what its client uses. |
| `uploads.clamav.address`, `uploads.clamav.timeout` | Turns on [virus scanning](tools/uploads.md#virus-scanning) (`LARANAIL_MULTISTORAGE_CLAMAV`). |
| `uploads.defaults` | What every [upload profile](tools/uploads.md) starts from. |
| `http.enabled` | Turns on the [HTTP API](tools/http-api.md) (`LARANAIL_MULTISTORAGE_HTTP`; default off). |
| `http.prefix`, `http.upload_middleware`, `http.download_middleware` | Where the routes live and what guards them. |

## Disks

`services.all` carries one entry per disk, keyed by its `MultiStorageDiskEnum` value, each with a
`config` block. Every setting reads a `LARANAIL_MULTISTORAGE_<DISK>_<SETTING>` environment variable,
so most applications only edit `.env`:

```dotenv
LARANAIL_MULTISTORAGE_DEFAULT=cloudflare_r2
LARANAIL_MULTISTORAGE_R2_ACCOUNT_ID=8d4c1f…
LARANAIL_MULTISTORAGE_R2_KEY=…
LARANAIL_MULTISTORAGE_R2_SECRET=…
LARANAIL_MULTISTORAGE_R2_BUCKET=invoices
```

DigitalOcean Spaces still reads the `DO_*` names it used before (`DO_ACCESS_KEY_ID`,
`DO_SECRET_ACCESS_KEY`, `DO_DEFAULT_REGION`, `DO_BUCKET`, …) when the `LARANAIL_MULTISTORAGE_DO_*`
ones are unset.

The settings each disk accepts, and which are required, are on the [Disks](tools/disks.md) page.

---

[← Docs index](../README.md#documentation)
