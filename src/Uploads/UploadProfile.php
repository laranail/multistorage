<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use InvalidArgumentException;
use Simtabi\Laranail\MultiStorage\Support\SafePath;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

/**
 * What one upload is allowed to be. Immutable: every method returns a new profile. Starts from
 * laranail.multistorage.uploads.defaults, is validated on every change, and round-trips through
 * toArray() so it can be sealed into a token or stored by an application.
 */
final readonly class UploadProfile
{
    public const int MIN_PART = 5 * 1024 * 1024;

    public const int MAX_PART = 5 * 1024 * 1024 * 1024;

    /**
     * @param list<string> $allowedMimeTypes
     * @param list<string> $blockedExtensions
     */
    private function __construct(
        public ?string $disk,
        public string $folder,
        public array $allowedMimeTypes,
        public array $blockedExtensions,
        public int $maxSize,
        public int $minSize,
        public int $partSize,
        public int $concurrency,
        public int $urlTtl,
        public int $ttl,
        public int $maxImagePixels,
        public string $visibility,
        public bool $checksum,
        public ?int $maxFiles,
        public bool $queued,
        public int $chunkSize,
    ) {
        if ($chunkSize < 65536 || $chunkSize > 104857600) {
            throw new InvalidArgumentException('The chunk size must be between 64 KiB and 100 MiB.');
        }

        if ($maxFiles !== null && ($maxFiles < 1 || $maxFiles > 1000)) {
            throw new InvalidArgumentException('maxFiles is 1-1000, or null for no limit.');
        }

        if ($allowedMimeTypes === []) {
            throw new InvalidArgumentException('An upload profile needs at least one allowed MIME type.');
        }

        foreach ($allowedMimeTypes as $type) {
            if (preg_match('#^[a-z0-9.+-]+/([a-z0-9.+-]+|\*)$#', $type) !== 1 || str_starts_with($type, '*')) {
                throw new InvalidArgumentException("[{$type}] is not a MIME type or a type/* wildcard.");
            }
        }

        if ($minSize < 1 || $maxSize < $minSize) {
            throw new InvalidArgumentException('Sizes must satisfy 1 <= minSize <= maxSize.');
        }

        if ($partSize < self::MIN_PART || $partSize > self::MAX_PART) {
            throw new InvalidArgumentException('The part size must be between 5 MiB and 5 GiB.');
        }

        if ($concurrency < 1 || $concurrency > 16 || $urlTtl < 60 || $urlTtl > 604800 || $ttl < 60 || $maxImagePixels < 1) {
            throw new InvalidArgumentException('concurrency is 1-16, urlTtl 60-604800 seconds, ttl at least 60, maxImagePixels at least 1.');
        }

        if (! in_array($visibility, ['private', 'public'], true)) {
            throw new InvalidArgumentException('Visibility is private or public.');
        }

        if ($disk !== null && MultiStorageDiskEnum::tryFrom($disk) === null) {
            throw new InvalidArgumentException("Unsupported disk: {$disk}");
        }
    }

    public static function make(): self
    {
        return self::fromArray([]);
    }

    /** @param array<string, mixed> $values keys as in toArray(); missing ones take the defaults */
    public static function fromArray(array $values): self
    {
        $defaults = (array) config('laranail.multistorage.uploads.defaults', []);
        // The class's own settings too, so a config file published by an earlier release still works.
        $unknown = array_diff(array_keys($values), array_keys($defaults), array_keys(get_class_vars(self::class)));

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown upload profile keys: ' . implode(', ', $unknown));
        }

        $all = $values + $defaults;
        $folder = trim((string) $all['folder'], '/');

        return new self(
            disk: $all['disk'] instanceof MultiStorageDiskEnum ? $all['disk']->value : $all['disk'],
            folder: $folder === '' ? '' : SafePath::relative($folder),
            allowedMimeTypes: array_values(array_map('strtolower', (array) $all['allowedMimeTypes'])),
            blockedExtensions: array_values(array_map('strtolower', (array) $all['blockedExtensions'])),
            maxSize: (int) $all['maxSize'],
            minSize: (int) $all['minSize'],
            partSize: (int) $all['partSize'],
            concurrency: (int) $all['concurrency'],
            urlTtl: (int) $all['urlTtl'],
            ttl: (int) $all['ttl'],
            maxImagePixels: (int) $all['maxImagePixels'],
            visibility: (string) $all['visibility'],
            checksum: (bool) $all['checksum'],
            maxFiles: isset($all['maxFiles']) ? (int) $all['maxFiles'] : null,
            queued: (bool) ($all['queued'] ?? false),
            chunkSize: (int) ($all['chunkSize'] ?? 2 * 1024 * 1024),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function disk(MultiStorageDiskEnum $disk): self
    {
        return $this->with('disk', $disk->value);
    }

    public function folder(string $folder): self
    {
        return $this->with('folder', $folder);
    }

    /** @param list<string> $types exact types or type/*; SVG, HTML and XML must be named exactly */
    public function allowedMimeTypes(array $types): self
    {
        return $this->with('allowedMimeTypes', $types);
    }

    /** @param list<string> $extensions */
    public function blockedExtensions(array $extensions): self
    {
        return $this->with('blockedExtensions', $extensions);
    }

    public function maxSize(int $bytes): self
    {
        return $this->with('maxSize', $bytes);
    }

    public function minSize(int $bytes): self
    {
        return $this->with('minSize', $bytes);
    }

    public function partSize(int $bytes): self
    {
        return $this->with('partSize', $bytes);
    }

    public function concurrency(int $parts): self
    {
        return $this->with('concurrency', $parts);
    }

    /** How long one signed part URL lives. */
    public function urlTtl(int $seconds): self
    {
        return $this->with('urlTtl', $seconds);
    }

    /** How long a grant, and then the upload it starts, may take. */
    public function ttl(int $seconds): self
    {
        return $this->with('ttl', $seconds);
    }

    public function maxImagePixels(int $pixels): self
    {
        return $this->with('maxImagePixels', $pixels);
    }

    /** Applies to uploads through the server. Direct uploads are always private. */
    public function visibility(string $visibility): self
    {
        return $this->with('visibility', $visibility);
    }

    public function withChecksum(bool $on = true): self
    {
        return $this->with('checksum', $on);
    }

    /** How many files one grant may have accepted. Null is no limit. */
    public function maxFiles(?int $files): self
    {
        return $this->with('maxFiles', $files);
    }

    /** Verify direct uploads in a queued job, so large files are not bound by the request timeout. */
    public function queued(bool $on = true): self
    {
        return $this->with('queued', $on);
    }

    /** Chunked uploads only. Keep it within PHP's upload_max_filesize. */
    public function chunkSize(int $bytes): self
    {
        return $this->with('chunkSize', $bytes);
    }

    private function with(string $key, mixed $value): self
    {
        return self::fromArray([$key => $value] + $this->toArray());
    }
}
