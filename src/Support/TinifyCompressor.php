<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support;

use Exception;
use Throwable;
use Simtabi\Laranail\MultiStorage\Contracts\ImageCompressor;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

/**
 * Compresses through the TinyPNG API. The key is laranail.multistorage.tinify_key.
 */
final readonly class TinifyCompressor implements ImageCompressor
{
    public function __construct(private ?string $key) {}

    public function compress(string $content): string
    {
        if ($this->key === null || $this->key === '') {
            throw MultiStorageException::compressionNotConfigured();
        }

        try {
            \Tinify\setKey($this->key);

            return \Tinify\fromBuffer($content)->toBuffer();
        } catch (Throwable $e) {
            throw new MultiStorageException('TinyPNG could not compress the image: ' . $e->getMessage(), 0, $e instanceof Exception ? $e : null);
        }
    }
}
