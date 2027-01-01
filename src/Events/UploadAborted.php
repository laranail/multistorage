<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Events;

/** A direct or chunked upload was cancelled before it was accepted. */
final readonly class UploadAborted
{
    public function __construct(
        public string $name,
        public ?string $userId,
    ) {}
}
