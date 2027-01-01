<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Events;

/** A rule refused an upload. $name is what the client sent, so escape it wherever you show it. */
final readonly class UploadRefused
{
    public function __construct(
        public string $reason,
        public string $message,
        public string $name,
        public ?string $userId,
    ) {}
}
