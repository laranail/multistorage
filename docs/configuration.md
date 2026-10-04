# Configuration

Every key in `config/laranail/multistorage.php` (published from the package's `config/multistorage.php`). See the
[Documentation index](../README.md#documentation).

## Keys

| Key | Purpose |
|-----|---------|
| `tinify_key` | [TinyPNG](https://tinypng.com/) API key for optional image compression on upload (`TINIFY_API_KEY`). |
| `root_folder_name` | Root folder prepended to paths (`KABATI_FOLDER`, default `kabati`). |
| `use_path_style_endpoint` | Use path-style S3 endpoints where required. |
| `services.default` | The disk used when none is passed (default `MultiStorageDiskEnum::LOCAL_DISK`). |
| `services.all.<disk>` | Per-disk entry: `name`, `url`, and a `config` block of credentials. |

## Disks

`services.all` carries one entry per [supported disk](../README.md#supported-disks), each keyed by its
`MultiStorageDiskEnum` value with a `config` block. For example, DigitalOcean Spaces:

```php
'digitalocean_spaces' => [
    'name'   => 'Digital Ocean Spaces',
    'config' => [
        'key'    => env('DO_ACCESS_KEY_ID'),
        'secret' => env('DO_SECRET_ACCESS_KEY'),
        'region' => env('DO_DEFAULT_REGION'),
        'bucket' => env('DO_BUCKET'),
        // …endpoint / CDN / folder
    ],
],
```

Each provider reads its own env vars; set only the ones for the disks you use, then select a disk via
`MultiStorageDiskEnum` (see [Storage API](tools/api.md)).

---

[← Docs index](../README.md#documentation)
