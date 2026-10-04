# Configuration

Every key in `config/laranail/multistorage.php` (published from the package's `config/multistorage.php`). See the
[Documentation index](../README.md#documentation).

## Keys

| Key | Purpose |
|-----|---------|
| `tinify_key` | [TinyPNG](https://tinypng.com/) API key for `withCompression()` (`LARANAIL_MULTISTORAGE_TINIFY_KEY`, falling back to `TINIFY_API_KEY`). |
| `root_folder_name` | The folder `setFolder()` uses when called without one (`LARANAIL_MULTISTORAGE_ROOT_FOLDER`, falling back to `KABATI_FOLDER`; default `kabati`). Paths are not prefixed unless `setFolder()` is called. |
| `services.default` | The disk used when none is passed (`LARANAIL_MULTISTORAGE_DEFAULT`, default `local`). |
| `services.all.<disk>` | Per-disk entry: `name`, `url`, and a `config` block of settings. |
| `use_path_style_endpoint` | Read by `ServiceConfigTrait::isUsePathStyleEndpoint()`. Each disk's own `use_path_style_endpoint` setting is what its client uses. |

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
