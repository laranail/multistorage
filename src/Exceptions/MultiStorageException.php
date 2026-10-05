<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Exceptions;

use Exception;

class MultiStorageException extends Exception
{
    /**
     * Construct the exception.
     *
     * @param string $message The Exception message to throw.
     * @param int $code The Exception code.
     * @param Exception|null $previous The previous exception used for the exception chaining.
     */
    public function __construct($message = '', $code = 0, ?Exception $previous = null)
    {
        // You can implement any custom logic here, if needed
        parent::__construct($message, $code, $previous);
    }

    /**
     * Custom string representation of the exception.
     *
     * Here, you can customize how the exception is converted to a string, potentially including additional
     * information such as timestamps, user IDs, etc., for better debugging.
     *
     * @return string
     */
    public function __toString()
    {
        return __CLASS__ . ": [{$this->code}]: {$this->message}\n";
    }

    /**
     * The disk's optional Flysystem adapter is not installed. Construction never needs it; the first
     * operation does, so this names the exact package to add.
     */
    public static function missingAdapter(string $disk, string $package): self
    {
        return new self("The [{$disk}] disk needs {$package}. Install it with: composer require {$package}");
    }

    /**
     * A setting the disk cannot work without is empty.
     *
     * @param list<string> $keys
     */
    public static function missingConfig(string $disk, array $keys): self
    {
        $where = implode(', ', array_map(static fn (string $k): string => "laranail.multistorage.services.all.{$disk}.config.{$k}", $keys));

        return new self("The [{$disk}] disk is not configured: set {$where}.");
    }

    public static function unsupportedDisk(string $disk): self
    {
        return new self("Unsupported disk: {$disk}");
    }

    public static function compressionNotConfigured(): self
    {
        return new self('Image compression is on but no TinyPNG key is set: set laranail.multistorage.tinify_key (TINIFY_API_KEY).');
    }

    public static function authenticationFailed(string $disk, string $reason): self
    {
        return new self("The [{$disk}] disk could not obtain an access token: {$reason}");
    }

    /**
     * Additional custom methods can be defined here.
     * For example, you might want methods for logging the exception or for providing user-friendly error messages.
     */
}
