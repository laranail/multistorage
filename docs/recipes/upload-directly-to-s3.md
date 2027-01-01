# Upload large files directly to S3

Send multipart uploads from the browser to the bucket. See the [Documentation index](../../README.md#documentation).

## Steps

1. Configure an S3-compatible [disk](../tools/disks.md), turn on the [HTTP API](../tools/http-api.md) and publish the [assets](../tools/javascript.md).
2. Allow your site, and only your site, in the bucket's CORS rules:

   ```json
   [{ "AllowedOrigins": ["https://app.example.com"], "AllowedMethods": ["PUT"], "AllowedHeaders": ["*"], "ExposeHeaders": ["ETag"] }]
   ```

3. Have the bucket clear what was never accepted, which otherwise stays and is billed. With a disk `root`, put it before `.pending/`:

   ```json
   { "Rules": [
     { "ID": "abort-multipart", "Status": "Enabled", "Filter": { "Prefix": "" }, "AbortIncompleteMultipartUpload": { "DaysAfterInitiation": 2 } },
     { "ID": "expire-pending", "Status": "Enabled", "Filter": { "Prefix": ".pending/" }, "Expiration": { "Days": 2 } }
   ] }
   ```

4. Render the component:

   ```blade
   <x-laranail-multistorage::uploader
       :profile="\Simtabi\Laranail\MultiStorage\Uploads\UploadProfile::make()->disk(\Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum::AMAZON_S3)"
       name="video" />
   ```

> The browser must be able to reach the disk's endpoint. A store addressed by an internal host name, such as MinIO inside Docker, produces URLs that do not work.

> Providers differ in CORS and lifecycle support. The package's tests use the AWS SDK's mock handler; no live bucket has been run against it.

---

[← Docs index](../../README.md#documentation)
