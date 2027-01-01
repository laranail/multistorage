<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use finfo;
use Symfony\Component\Mime\MimeTypes;
use Simtabi\Laranail\MimeTypes\Enum\MimeType;
use Simtabi\Laranail\MimeTypes\MimeTypeRegistry;
use Simtabi\Laranail\MultiStorage\Support\SafePath;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

/**
 * The content and name checks shared by both upload routes. The type is decided by the bytes, never
 * by what the client says.
 */
final class FileInspector
{
    /** How many leading bytes inspection needs. */
    public const int HEAD_BYTES = 1048576;

    /** Types a browser may execute. A wildcard never matches them. */
    private const array ACTIVE = [MimeType::IMAGE_SVG_PLUS_XML->value, MimeType::TEXT_HTML->value, MimeType::APPLICATION_XHTML_PLUS_XML->value, MimeType::TEXT_XML->value, MimeType::APPLICATION_XML->value, MimeType::TEXT_JAVASCRIPT->value, MimeType::APPLICATION_JAVASCRIPT->value];

    /** Declared type => what libmagic legitimately reports for it. */
    private const array ALIASES = [
        MimeType::APPLICATION_VND_OPENXMLFORMATS_OFFICEDOCUMENT_WORDPROCESSINGML_DOCUMENT->value   => [MimeType::APPLICATION_ZIP->value],
        MimeType::APPLICATION_VND_OPENXMLFORMATS_OFFICEDOCUMENT_SPREADSHEETML_SHEET->value         => [MimeType::APPLICATION_ZIP->value],
        MimeType::APPLICATION_VND_OPENXMLFORMATS_OFFICEDOCUMENT_PRESENTATIONML_PRESENTATION->value => [MimeType::APPLICATION_ZIP->value],
        MimeType::TEXT_CSV->value                                                                  => [MimeType::TEXT_PLAIN->value],
        // libmagic calls any evenly comma-separated text CSV.
        MimeType::TEXT_PLAIN->value => [MimeType::TEXT_CSV->value],
    ];

    private const array MEASURABLE = [MimeType::IMAGE_JPEG->value, MimeType::IMAGE_PNG->value, MimeType::IMAGE_GIF->value, MimeType::IMAGE_WEBP->value];

    /** The standard name of a declared or detected type. */
    public function canonical(string $mime, string $name): string
    {
        $mime = strtolower(trim($mime));

        // Windows browsers report .csv as an Excel type.
        if ($mime === MimeType::APPLICATION_VND_MS_EXCEL->value && str_ends_with(strtolower($name), '.csv')) {
            return MimeType::TEXT_CSV->value;
        }

        return MimeTypeRegistry::ALIASES[$mime] ?? $mime;
    }

    /** Checks possible before any byte is stored. Returns the cleaned filename. */
    public function declared(UploadProfile $profile, string $name, int $size, ?string $mime): string
    {
        $name = SafePath::filename($name);

        if ($size < $profile->minSize || $size > $profile->maxSize) {
            throw new UploadRejected('size', "The file must be between {$profile->minSize} and {$profile->maxSize} bytes.", 413);
        }

        // Every dotted segment, so that "shell.php.jpg" is refused too.
        $segments = array_slice(explode('.', strtolower($name)), 1);

        if (array_intersect($segments, $profile->blockedExtensions) !== []) {
            throw new UploadRejected('extension', 'This file extension is not allowed.');
        }

        // null when the bytes are already on hand and content() will decide.
        if ($mime !== null) {
            $this->assertAllowed($profile, $this->canonical($mime, $name));
        }

        return $name;
    }

    /**
     * Check the bytes, and return the accepted type and the extension to store it under.
     *
     * @param string $head the first HEAD_BYTES of the file
     *
     * @return array{mime: string, extension: string}
     */
    public function content(UploadProfile $profile, string $head, string $name, string $declared): array
    {
        $detected = $this->canonical((string) (new finfo(FILEINFO_MIME_TYPE))->buffer($head), $name);
        $declared = $this->canonical($declared, $name);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = $detected;

        if ($detected !== $declared && in_array($detected, self::ALIASES[$declared] ?? [], true)
            && in_array($extension, MimeTypes::getDefault()->getExtensions($declared), true)) {
            $mime = $declared;
        }

        $this->assertAllowed($profile, $mime);

        if (in_array($mime, self::MEASURABLE, true)) {
            $size = @getimagesizefromstring($head);

            if ($size === false) {
                throw new UploadRejected('image', 'The image could not be read.');
            }

            if ($profile->maxImagePixels < $size[0] * $size[1]) {
                throw new UploadRejected('image', 'The image has too many pixels.');
            }
        }

        $extension = $this->extensionFor($mime, $name);

        if (in_array($extension, $profile->blockedExtensions, true)) {
            throw new UploadRejected('extension', 'This file type is not allowed.');
        }

        return ['mime' => $mime, 'extension' => $extension];
    }

    /** The extension to store a file of this type under: the name's own when it fits the type. */
    public function extensionFor(string $mime, string $name): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $known = MimeTypes::getDefault()->getExtensions($this->canonical($mime, $name));

        return in_array($extension, $known, true) ? $extension : ($known[0] ?? 'bin');
    }

    private function assertAllowed(UploadProfile $profile, string $mime): void
    {
        $wildcard = strstr($mime, '/', true) . '/*';

        if (in_array($mime, $profile->allowedMimeTypes, true)
            || (! in_array($mime, self::ACTIVE, true) && in_array($wildcard, $profile->allowedMimeTypes, true))) {
            return;
        }

        throw new UploadRejected('type', 'This file type is not allowed.');
    }
}
