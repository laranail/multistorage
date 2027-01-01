<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Helpers;

use Simtabi\Laranail\MimeTypes\Enum\MimeType;

class FileSecurityUtility
{
    /**
     * Validate and sanitize the file path and name.
     *
     * @param string $filePath The original file path.
     *
     * @return string The sanitized file path.
     */
    public static function sanitizeFilePath(string $filePath): string
    {
        // Strip out any directory traversal issues
        $sanitizedPath = str_replace(['../', '..\\', './', '.\\'], '', $filePath);

        // Ensure the filename does not contain dangerous characters
        $sanitizedPath = preg_replace('/[^a-zA-Z0-9\-\._\/]/', '', $sanitizedPath);

        // Prevent hidden files (files starting with a dot) as they could be .htaccess or similar
        return preg_replace('#(^|/)\.+#', '$1', $sanitizedPath);
    }

    /**
     * Validates if the file content type is allowed.
     *
     * @param string $mimeType The MIME type of the file.
     * @param array $allowedMimeTypes List of allowed MIME types.
     *
     * @return bool True if the MIME type is allowed, false otherwise.
     */
    public static function validateMimeType(string $mimeType, array $allowedMimeTypes = []): bool
    {
        // Default to a safe list of MIME types if none provided
        if (empty($allowedMimeTypes)) {
            $allowedMimeTypes = [
                MimeType::IMAGE_JPEG->value,
                MimeType::IMAGE_PNG->value,
                MimeType::APPLICATION_PDF->value,
                // Add other safe MIME types as needed
            ];
        }

        return in_array($mimeType, $allowedMimeTypes);
    }

    /**
     * Validates the file size against a specified maximum.
     *
     * @param int $fileSize The size of the file in bytes.
     * @param int|null $maxFileSize The maximum file size allowed in bytes. If null, no limit is enforced.
     *
     * @return bool True if the file size is within the allowed limit, false otherwise.
     */
    public static function validateFileSize(int $fileSize, ?int $maxFileSize = null): bool
    {
        // If no maximum file size is specified, assume the file size is valid
        if ($maxFileSize === null) {
            return true;
        }

        return $fileSize <= $maxFileSize;
    }
}
