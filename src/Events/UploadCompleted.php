<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Events;

use Simtabi\Laranail\MultiStorage\Uploads\StoredFile;

/**
 * A verified upload. Attach the file to your records here. A client that retries "complete" after a
 * lost response raises it again, so listeners must be idempotent on the path.
 */
final readonly class UploadCompleted
{
    public function __construct(
        public StoredFile $file,
        public ?string $userId,
    ) {}
}
