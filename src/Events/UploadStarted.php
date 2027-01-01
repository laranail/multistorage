<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Events;

/** A direct or chunked upload was opened. Nothing is stored or verified yet. */
final readonly class UploadStarted
{
    public function __construct(
        public string $disk,
        public string $name,
        public int $size,
        public ?string $userId,
    ) {}
}
