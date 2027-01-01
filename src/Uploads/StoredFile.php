<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

/** A file that passed every check. $path is relative to the disk, folder included. */
final readonly class StoredFile
{
    public function __construct(
        public string $disk,
        public string $path,
        public string $name,
        public int $size,
        public string $mime,
        public ?string $checksum = null,
    ) {}

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
