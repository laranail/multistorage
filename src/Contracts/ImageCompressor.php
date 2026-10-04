<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Contracts;

/**
 * Shrinks image bytes before a disk writes them. Bound to TinifyCompressor by default.
 */
interface ImageCompressor
{
    public function compress(string $content): string;
}
