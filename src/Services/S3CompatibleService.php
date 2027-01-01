<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Contracts\SupportsDirectUpload;

/**
 * One implementation for every store that speaks the S3 API.
 *
 * A provider differs only in where its endpoint lives and in two defaults, so a provider class is a
 * few lines: its endpoint (usually derived from the region), its default region, and whether it wants
 * path-style addressing. Anything set in the disk's config wins over those defaults, so a new region
 * or a private endpoint never needs a code change.
 *
 * Settings read from the disk's `config` block: key, secret, bucket, region, endpoint, url, root,
 * visibility, use_path_style_endpoint, retain_visibility, token, and `options` (merged into the S3 client's
 * constructor arguments, e.g. timeouts).
 */
abstract class S3CompatibleService extends MultiStorageServiceTemplate implements SupportsDirectUpload
{
    public function multipartClient(): S3Client
    {
        return $this->filesystem()->getClient();
    }

    public function bucket(): string
    {
        return (string) $this->setting('bucket');
    }

    /** Flysystem adds the disk's root itself; a direct SDK call has to. */
    public function objectKey(string $path): string
    {
        return $this->keyFor($this->path($path));
    }

    public function keyFor(string $target): string
    {
        $root = trim((string) $this->setting('root', ''), '/');

        return ($root === '' ? '' : $root . '/') . $target;
    }

    /**
     * The disk configuration handed to Laravel's s3 driver.
     */
    public function diskConfig(): array
    {
        $this->requireSettings($this->requiredSettings());

        $region = (string) $this->setting('region', $this->defaultRegion());

        return array_filter([
            'driver'                  => 's3',
            'key'                     => $this->setting('key'),
            'secret'                  => $this->setting('secret'),
            'token'                   => $this->setting('token'),
            'region'                  => $region,
            'bucket'                  => $this->setting('bucket'),
            'endpoint'                => $this->setting('endpoint', $this->endpointFor($region)),
            'url'                     => $this->setting('url', $this->setting('cdn_endpoint')),
            'root'                    => $this->setting('root'),
            'visibility'              => $this->setting('visibility'),
            'use_path_style_endpoint' => filter_var($this->setting('use_path_style_endpoint', $this->defaultPathStyle()), FILTER_VALIDATE_BOOL),
            'retain_visibility'       => filter_var($this->setting('retain_visibility', $this->defaultRetainVisibility()), FILTER_VALIDATE_BOOL),
            'throw'                   => true,
        ], static fn (mixed $value): bool => $value !== null) + (array) $this->setting('options', []);
    }

    /** The endpoint for a region, or null for AWS's own resolution. */
    protected function endpointFor(string $region): ?string
    {
        return null;
    }

    protected function defaultRegion(): string
    {
        return 'us-east-1';
    }

    protected function defaultPathStyle(): bool
    {
        return false;
    }

    /**
     * Whether copy() reads the source's ACL to give the copy the same visibility.
     *
     * Flysystem does that with GetObjectAcl, which Cloudflare R2, Backblaze B2 and several other
     * S3-compatible stores do not implement, so with it on every copy() and move() there fails. Off by
     * default for them; on for AWS, which implements ACLs. A disk's `retain_visibility` setting wins.
     */
    protected function defaultRetainVisibility(): bool
    {
        return false;
    }

    /**
     * Settings the provider cannot work without.
     *
     * @return list<string>
     */
    protected function requiredSettings(): array
    {
        return ['key', 'secret', 'bucket'];
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(AwsS3V3Adapter::class, 'league/flysystem-aws-s3-v3');

        return Storage::build($this->diskConfig());
    }
}
