<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Downloads;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Simtabi\Laranail\MimeTypes\Enum\MimeType;
use Illuminate\Contracts\Routing\UrlGenerator;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Simtabi\Laranail\MultiStorage\Support\SafePath;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Contracts\SupportsDirectUpload;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Serve a stored file safely, from any disk. Fluent and headless:
 *
 *     $downloader->from('amazon_s3')->within("users/{$id}")->file($path)->as('report.pdf')->response($request);
 *
 * It does not decide who may read a file: authorise first, then build the download.
 */
final class Downloader
{
    /** Types safe to render in the browser. Anything else is always an attachment. */
    private const array INLINE = [MimeType::IMAGE_JPEG->value, MimeType::IMAGE_PNG->value, MimeType::IMAGE_GIF->value, MimeType::IMAGE_WEBP->value, MimeType::IMAGE_AVIF->value, MimeType::APPLICATION_PDF->value, MimeType::TEXT_PLAIN->value, MimeType::VIDEO_MP4->value, MimeType::VIDEO_WEBM->value, MimeType::AUDIO_MPEG->value, MimeType::AUDIO_MP4->value, MimeType::AUDIO_OGG->value];

    private const int CHUNK = 1048576;

    private ?string $disk = null;

    private string $folder = '';

    private string $path = '';

    private ?string $name = null;

    private bool $inline = false;

    public function __construct(
        private readonly MultiStorage $storage,
        private readonly SealedToken $tokens,
        private readonly UrlGenerator $urls,
    ) {}

    public function from(?string $disk): self
    {
        return $this->with('disk', $disk);
    }

    /** Confine file() to this folder. */
    public function within(string $folder): self
    {
        return $this->with('folder', trim($folder, '/') === '' ? '' : SafePath::relative($folder));
    }

    public function file(string $path): self
    {
        return $this->with('path', SafePath::relative($path));
    }

    public function as(?string $name): self
    {
        return $this->with('name', $name === null ? null : SafePath::filename($name));
    }

    /** Show in the browser, for the types where that is safe. */
    public function inline(bool $inline = true): self
    {
        return $this->with('inline', $inline);
    }

    /** A streamed response with single-range, ETag and HEAD support. */
    public function response(Request $request): StreamedResponse
    {
        [$service, $target] = $this->locate();
        $disk = $service->filesystem();
        $size = (int) $disk->size($target);
        $modified = (int) $disk->lastModified($target);
        $etag = '"' . hash('xxh128', $target . '|' . $size . '|' . $modified) . '"';
        $mime = $this->mime($service, $target);

        $headers = [
            'Accept-Ranges'           => 'bytes',
            'Cache-Control'           => 'private, no-store',
            'Content-Disposition'     => $this->disposition($mime),
            'Content-Security-Policy' => $mime === MimeType::APPLICATION_PDF->value ? "default-src 'none'" : "default-src 'none'; sandbox",
            'Content-Type'            => $mime,
            'ETag'                    => $etag,
            'X-Content-Type-Options'  => 'nosniff',
        ];

        if ($request->headers->get('If-None-Match') === $etag) {
            return new StreamedResponse(static function (): void {}, 304, $headers);
        }

        $range = in_array($request->headers->get('If-Range'), [null, $etag], true)
            ? $this->range($request->headers->get('Range'), $size)
            : null;

        if ($range === false) {
            return new StreamedResponse(static function (): void {}, 416, ['Content-Range' => "bytes */{$size}"] + $headers);
        }

        [$start, $end] = $range ?? [0, $size - 1];
        $headers['Content-Length'] = (string) ($end - $start + 1);

        if ($range !== null) {
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }

        $head = $request->isMethod('HEAD') || $size === 0;

        return new StreamedResponse(
            fn () => $head ? null : $this->send($service, $target, $start, $end, $range !== null),
            $range === null ? 200 : 206,
            $headers,
        );
    }

    /** A short-lived URL straight to the store, for disks that can sign one. */
    public function temporaryUrl(int $seconds = 300): string
    {
        [$service, $target] = $this->locate();

        return $service->filesystem()->temporaryUrl($target, Carbon::now()->addSeconds($seconds), [
            'ResponseContentDisposition' => $this->disposition($this->mime($service, $target)),
        ]);
    }

    public function redirect(int $seconds = 300): RedirectResponse
    {
        return new RedirectResponse($this->temporaryUrl($seconds), 302, ['Cache-Control' => 'private, no-store']);
    }

    /** An expiring link through this application (needs the HTTP routes). Bound to a user if given. */
    public function link(int $seconds = 300, int|string|null $userId = null): string
    {
        $data = ['disk' => $this->disk, 'folder' => $this->folder, 'path' => $this->path, 'name' => $this->name, 'inline' => $this->inline];

        return $this->urls->route('laranail-multistorage.downloads.show', [
            'token' => $this->tokens->seal('download', $data, $userId, $seconds),
        ]);
    }

    public function fromToken(string $token, int|string|null $userId = null): self
    {
        $data = $this->tokens->open('download', $token, $userId);

        return $this->from($data['disk'])->within($data['folder'])->file($data['path'])->as($data['name'])->inline($data['inline']);
    }

    private function with(string $property, mixed $value): self
    {
        $clone = clone $this;
        $clone->{$property} = $value;

        return $clone;
    }

    /** @return array{MultiStorageServiceTemplate, string} */
    private function locate(): array
    {
        $service = $this->disk === null ? $this->storage->getService() : $this->storage->disk($this->disk);
        $relative = $this->path === '' ? '' : ltrim($this->folder . '/' . $this->path, '/');
        $target = $relative === '' ? '' : $service->path($relative);

        if ($target === '' || ! $service->filesystem()->exists($target)) {
            throw new UploadRejected('missing', 'The file does not exist.', 404);
        }

        return [$service, $target];
    }

    private function mime(MultiStorageServiceTemplate $service, string $target): string
    {
        try {
            return strtolower((string) $service->filesystem()->mimeType($target)) ?: MimeType::APPLICATION_OCTET_STREAM->value;
        } catch (Throwable) {
            return MimeType::APPLICATION_OCTET_STREAM->value;
        }
    }

    private function disposition(string $mime): string
    {
        $name = $this->name ?? SafePath::filename(basename($this->path));
        $ascii = (string) preg_replace('/[^\x20-\x7e]|["\\\\\/%]/', '_', $name);

        return HeaderUtils::makeDisposition(
            $this->inline && in_array($mime, self::INLINE, true) ? 'inline' : 'attachment',
            $name,
            $ascii,
        );
    }

    /**
     * null to send everything (no range, or one this does not serve), false when unsatisfiable.
     *
     * @return array{int, int}|false|null
     */
    private function range(?string $header, int $size): array|false|null
    {
        if ($header === null || preg_match('/^bytes=(\d{0,18})-(\d{0,18})$/', $header, $m) !== 1 || ($m[1] === '' && $m[2] === '')) {
            return null;
        }

        if ($m[1] === '') {
            return (int) $m[2] === 0 || $size === 0 ? false : [max(0, $size - (int) $m[2]), $size - 1];
        }

        $start = (int) $m[1];
        $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);

        return $start >= $size || $end < $start ? false : [$start, $end];
    }

    private function send(MultiStorageServiceTemplate $service, string $target, int $start, int $end, bool $partial): void
    {
        if ($service instanceof SupportsDirectUpload) {
            // Stream from the store: its filesystem would fetch the whole object before the first byte.
            $body = $service->multipartClient()->getObject([
                'Bucket' => $service->bucket(),
                'Key'    => $service->keyFor($target),
                '@http'  => ['stream' => true],
            ] + ($partial ? ['Range' => "bytes={$start}-{$end}"] : []))['Body'];

            while (! $body->eof()) {
                echo $body->read(self::CHUNK);
                flush();
            }

            return;
        }

        $stream = $service->filesystem()->readStream($target);

        if ($start > 0 && (! stream_get_meta_data($stream)['seekable'] || fseek($stream, $start) !== 0)) {
            for ($skip = $start; $skip > 0 && ! feof($stream); $skip -= strlen((string) fread($stream, min($skip, self::CHUNK)))) {
            }
        }

        for ($left = $end - $start + 1; $left > 0 && ! feof($stream);) {
            $chunk = (string) fread($stream, min($left, self::CHUNK));
            $left -= strlen($chunk);
            echo $chunk;
            flush();
        }

        fclose($stream);
    }
}
