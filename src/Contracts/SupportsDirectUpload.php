<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Contracts;

use Aws\S3\S3Client;

/** A disk a browser can upload to with signed S3 multipart requests. */
interface SupportsDirectUpload
{
    public function multipartClient(): S3Client;

    public function bucket(): string;

    /** The object key for a path: the disk's root and folder, then the path. */
    public function objectKey(string $path): string;

    /** The object key for a path that already includes the folder. */
    public function keyFor(string $target): string;
}
