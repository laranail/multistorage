# Disks

25 disks, one per `MultiStorageDiskEnum` case, all driven through the same [Storage API](api.md).
See the [Documentation index](../../README.md#documentation).

Each disk reads the `config` block under `laranail.multistorage.services.all.<value>`, and every
setting there has a `LARANAIL_MULTISTORAGE_*` environment variable in the published config. A disk is
built on its first operation, not when the service is created, so creating a service never needs the
network or the disk's optional package; the first operation then names whatever is missing.

## S3-compatible

Fifteen disks speak the S3 API and share one implementation (`S3CompatibleService`) through Laravel's
`s3` driver, which needs `league/flysystem-aws-s3-v3` (installed with this package). They differ only
in their endpoint and two defaults.

| Case | Value | Endpoint | Default region | Path-style |
|---|---|---|---|---|
| `AMAZON_S3` | `amazon_s3` | resolved by the AWS SDK | `us-east-1` | no |
| `CLOUDFLARE_R2` | `cloudflare_r2` | `https://<account_id>.r2.cloudflarestorage.com` | `auto` | yes |
| `CONTABO` | `contabo` | `https://<region>.contabostorage.com` | `eu2` | yes |
| `BACKBLAZE_B2` | `backblaze_b2` | `https://s3.<region>.backblazeb2.com` | `us-west-004` | no |
| `IDRIVE_E2` | `idrive_e2` | per account: `endpoint` is required | `us-east-1` | yes |
| `STORJ` | `storj` | `https://gateway.storjshare.io` | `us1` | yes |
| `WASABI` | `wasabi` | `https://s3.<region>.wasabisys.com` | `us-east-1` | no |
| `DIGITALOCEAN_SPACES` | `digitalocean_spaces` | `https://<region>.digitaloceanspaces.com` | `nyc3` | no |
| `MINIO` | `minio` | `endpoint` is required | `us-east-1` | yes |
| `HETZNER` | `hetzner` | `https://<region>.your-objectstorage.com` | `fsn1` | no |
| `LINODE` | `linode` | `https://<region>.linodeobjects.com` | `us-east-1` | no |
| `SCALEWAY` | `scaleway` | `https://s3.<region>.scw.cloud` | `fr-par` | no |
| `VULTR` | `vultr` | `https://<region>.vultrobjects.com` | `ewr1` | no |
| `OVHCLOUD` | `ovhcloud` | `https://s3.<region>.io.cloud.ovh.net` | `gra` | no |
| `S3_COMPATIBLE` | `s3_compatible` | `endpoint` is required | `us-east-1` | yes |

Settings: `key`, `secret` and `bucket` (required), `region`, `endpoint`, `url` (a public or CDN base
for `url()`), `root` (a prefix inside the bucket), `visibility`, `use_path_style_endpoint`,
`retain_visibility`, `token`, and `options` (merged into the S3 client's arguments, for timeouts and
the like). A configured `endpoint` or `use_path_style_endpoint` always wins over the defaults above, so
a new region or a private endpoint needs no code change.

> `copy()` and `move()` on S3 normally read the source's ACL first, with `GetObjectAcl`. R2, B2 and
> several other S3-compatible stores do not implement it, so `retain_visibility` is off for every disk
> here except Amazon S3. Turn it on for a store that supports ACLs if copies must keep their
> visibility.

## Hosted drives and other stores

| Case | Value | Package to install | Settings |
|---|---|---|---|
| `LOCAL_DISK` | `local` | none | `disk`: a disk from the application's `config/filesystems.php` (default `local`) |
| `FTP` | `ftp` | `league/flysystem-ftp` (3.13 or later) | `host`, `username`, `password`, `port`, `root`, `passive`, `ssl`, `timeout` |
| `SFTP` | `sftp` | `league/flysystem-sftp-v3` (3.13 or later) | `host`, `username`, `password` or `private_key` (+ `passphrase`), `host_fingerprint`, `port`, `root`, `timeout` |
| `GOOGLE_CLOUD_STORAGE` | `google_cloud_storage` | `league/flysystem-google-cloud-storage` | `bucket`, `project_id`, `key_file` (path or decoded JSON; default credentials without it), `root`, `url` |
| `AZURE_BLOB` | `azure_blob` | `azure-oss/storage-blob-flysystem` | `connection_string`, `container`, `root` |
| `BUNNY` | `bunny` | `platformcommunity/flysystem-bunnycdn` | `storage_zone`, `api_key` (the zone's password), `region`, `pull_zone_url`, `root` |
| `DROPBOX` | `dropbox` | `spatie/flysystem-dropbox` | `app_key`, `app_secret`, `refresh_token` (or a fixed `access_token`), `root` |
| `GOOGLE_DRIVE` | `google_drive` | `masbug/flysystem-google-drive-ext` | `client_id`, `client_secret`, `refresh_token`, `folder`, `shared_folder_id`, `team_drive_id` |
| `MICROSOFT_ONEDRIVE` | `onedrive` | `justus/flysystem-onedrive` | `tenant_id`, `client_id`, `client_secret` (or a fixed `access_token`), `drive`, `directory_type` |
| `BOX` | `box` | none | `client_id`, `client_secret`, `subject_type`, `subject_id` (or a fixed `access_token`), `folder_id` |

Install a package only for the disks you use:

```bash
composer require spatie/flysystem-dropbox
```

## Tokens that expire

Dropbox, Microsoft Graph and Box hand out access tokens that last hours at most, so a disk configured
with one stops working the same day. Configure the long-lived credential instead (a refresh token, or
an app's client id and secret) and the disk exchanges it for a token on demand, caching it in the
application's cache until shortly before it expires. A Dropbox token rejected with 401 is dropped and
fetched again. A fixed `access_token` is still accepted, for scripts and tests.

- **OneDrive** uses an Entra ID app registration with the `Files.ReadWrite.All` application permission.
  `drive` is a drive id with `directory_type` `drives` (the default), or `<user>/drive` with
  `directory_type` `users`.
- **Box** uses a Box app with Client Credentials Grant: `subject_type` `enterprise` with the enterprise
  id as `subject_id`, or `user` with a user id.

## Box

Box has no maintained Flysystem 3 adapter, so the package carries its own, `Support\Box\BoxAdapter`.
Box addresses items by id, so each path is resolved by walking folders from `folder_id` (default `0`,
the account root), and missing folders are created on write. Uploads use Box's single-request
endpoint, which is limited to 50 MB per file. Box has no per-file visibility, so `setVisibility()`
throws.

## Disks that are not configured

An operation on a disk missing a required setting throws `MultiStorageException` naming each key, for
example *"The [wasabi] disk is not configured: set
laranail.multistorage.services.all.wasabi.config.key, …"*. A disk whose package is not installed
throws with the `composer require` line to run.

---

[← Docs index](../../README.md#documentation)
