<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services;

use finfo;
use Closure;
use Exception;
use Throwable;
use SplFileInfo;
use DateTimeInterface;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Filesystem as Flysystem;
use Simtabi\Laranail\MimeTypes\Enum\MimeType;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Contracts\ImageCompressor;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Traits\ServiceConfigTrait;
use Simtabi\Laranail\MultiStorage\Exceptions\FileOperationFailed;
use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Illuminate\Filesystem\FilesystemAdapter as LaravelFilesystemAdapter;

/**
 * Every operation, implemented once, against the filesystem a disk builds.
 *
 * A disk service supplies only buildFilesystem(). It is called on the first operation, never in the
 * constructor, so creating a service needs neither the network nor the disk's optional adapter.
 */
abstract class MultiStorageServiceTemplate implements MultiStorageInterface
{
    use ServiceConfigTrait;

    /** The image types TinyPNG accepts. */
    private const array COMPRESSIBLE = [MimeType::IMAGE_JPEG->value, MimeType::IMAGE_PNG->value, MimeType::IMAGE_WEBP->value, MimeType::IMAGE_AVIF->value];

    protected string $diskName;

    protected ?string $rootFolderName = null;

    protected array $config;

    protected ?object $client;

    protected string $bucket;

    protected ?Filesystem $filesystem = null;

    protected bool $compress = false;

    protected ?ImageCompressor $compressor = null;

    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        $this->config = $config;

        if ($diskName) {
            $this->setDisk(diskName: $diskName);
        }
    }

    /**
     * The underlying Laravel filesystem, built on first use.
     *
     * @throws MultiStorageException
     */
    public function filesystem(): Filesystem
    {
        return $this->filesystem ??= $this->buildFilesystem();
    }

    public function setFolder(?string $folderName = null): static
    {
        if (empty($folderName)) {
            $folderName = config('laranail.multistorage.root_folder_name');
        }

        $folderName = trim((string) $folderName, '/');

        if ($folderName !== '') {
            $this->refuseTraversal($folderName);
        }

        $this->rootFolderName = $folderName === '' ? null : $folderName . '/';

        return $this;
    }

    public function getFolder(): ?string
    {
        return $this->rootFolderName ?? null;
    }

    public function getRootFolderName(): ?string
    {
        return $this->rootFolderName;
    }

    public function setDisk(MultiStorageDiskEnum $diskName): static
    {
        $this->diskName = $diskName->value;

        return $this;
    }

    /**
     * Run image content through the configured ImageCompressor before it is written.
     */
    public function withCompression(bool $compress = true): static
    {
        $this->compress = $compress;

        return $this;
    }

    public function setCompressor(ImageCompressor $compressor): static
    {
        $this->compressor = $compressor;

        return $this;
    }

    /**
     * The path as stored: the folder set with setFolder(), then the path. With a folder set, a path
     * with a `..` segment is refused, because it would reach outside that folder.
     *
     * @throws MultiStorageException
     */
    public function path(string $path): string
    {
        $path = ltrim($path, '/');

        if ($this->rootFolderName === null) {
            return $path;
        }

        $this->refuseTraversal($path);

        return $this->rootFolderName . $path;
    }

    /**
     * @param string|resource|SplFileInfo $content
     */
    public function upload(string $path, mixed $content): static
    {
        $target = $this->path($path);
        $opened = null;

        if ($content instanceof SplFileInfo) {
            $content = $this->compress
                ? (string) file_get_contents($content->getRealPath())
                : ($opened = fopen($content->getRealPath(), 'rb'));
        }

        if ($this->compress && is_string($content)) {
            $content = $this->compressed($content);
        }

        try {
            $written = $this->guard('write', $target, fn () => $this->filesystem()->put($target, $content));
        } finally {
            if (is_resource($opened)) {
                fclose($opened);
            }
        }

        if ($written === false) {
            throw new FileOperationFailed("Could not write [{$target}] to the [{$this->diskName}] disk.");
        }

        return $this;
    }

    public function update(string $path, mixed $content): static
    {
        return $this->upload($path, $content);
    }

    public function delete(string $path): static
    {
        $target = $this->path($path);
        $this->guard('delete', $target, fn () => $this->filesystem()->delete($target));

        return $this;
    }

    public function rename(string $from, string $to): static
    {
        return $this->move($from, $to);
    }

    /**
     * The file's contents, or null when it does not exist.
     */
    public function retrieve(string $path): mixed
    {
        $target = $this->path($path);

        return $this->guard('read', $target, fn () => $this->filesystem()->exists($target) ? $this->filesystem()->get($target) : null);
    }

    public function exists(string $path): bool
    {
        $target = $this->path($path);

        return $this->guard('look for', $target, fn () => $this->filesystem()->exists($target));
    }

    public function copy(string $from, string $to): static
    {
        [$source, $target] = [$this->path($from), $this->path($to)];
        $this->guard('copy', $source, fn () => $this->filesystem()->copy($source, $target));

        return $this;
    }

    public function move(string $from, string $to): static
    {
        [$source, $target] = [$this->path($from), $this->path($to)];
        $this->guard('move', $source, fn () => $this->filesystem()->move($source, $target));

        return $this;
    }

    /**
     * Copy a file from this disk to another one, streamed rather than held in memory.
     */
    public function copyTo(MultiStorageInterface $target, string $from, ?string $to = null): static
    {
        $to ??= $from;

        if (! $target instanceof self) {
            $target->upload($to, $this->retrieve($from));

            return $this;
        }

        $source = $this->path($from);
        $stream = $this->guard('read', $source, fn () => $this->filesystem()->readStream($source));

        if (! is_resource($stream)) {
            throw new FileOperationFailed("Could not read [{$source}] from the [{$this->diskName}] disk.");
        }

        try {
            $target->upload($to, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $this;
    }

    /**
     * Copy a file to another disk, then delete it here.
     */
    public function moveTo(MultiStorageInterface $target, string $from, ?string $to = null): static
    {
        $this->copyTo($target, $from, $to);

        return $this->delete($from);
    }

    public function url(string $path): string
    {
        $target = $this->path($path);

        return $this->guard('link to', $target, fn () => $this->filesystem()->url($target));
    }

    public function temporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        $target = $this->path($path);

        return $this->guard('link to', $target, fn () => $this->filesystem()->temporaryUrl($target, $expiration, $options));
    }

    /**
     * Size, modification time and MIME type, plus EXIF for JPEG and TIFF images when the exif
     * extension is loaded. An empty array when the file does not exist.
     */
    public function fetchFileInfo(string $path): array
    {
        $target = $this->path($path);

        return $this->guard('inspect', $target, function () use ($target): array {
            $disk = $this->filesystem();

            if (! $disk->exists($target)) {
                return [];
            }

            $info = [
                'path'          => $target,
                'disk'          => $this->diskName,
                'size'          => $disk->size($target),
                'last_modified' => $disk->lastModified($target),
                'mimetype'      => $this->attempt(fn () => $disk->mimeType($target)),
            ];

            if (in_array($info['mimetype'], [MimeType::IMAGE_JPEG->value, MimeType::IMAGE_TIFF->value], true) && function_exists('exif_read_data')) {
                $info['exif'] = $this->exif((string) $disk->get($target));
            }

            return $info;
        });
    }

    /**
     * Checks if a given path is a remote URL or a local path.
     *
     * @param string $path The path to check.
     *
     * @return bool True if the path is remote, false if it's local.
     */
    public function isPathRemote(string $path): bool
    {
        return filter_var($path, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Build the Laravel filesystem this disk reads and writes through.
     *
     * @throws MultiStorageException
     */
    protected function buildFilesystem(): Filesystem
    {
        throw MultiStorageException::unsupportedDisk($this->diskName ?? static::class);
    }

    /**
     * The disk's own settings: the `config` block under its entry.
     */
    protected function settings(): array
    {
        return (array) ($this->config['config'] ?? []);
    }

    protected function setting(string $key, mixed $default = null): mixed
    {
        $value = $this->settings()[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    /**
     * @param list<string> $keys
     *
     * @throws MultiStorageException
     */
    protected function requireSettings(array $keys): void
    {
        $missing = array_values(array_filter($keys, fn (string $key): bool => $this->setting($key) === null));

        if ($missing !== []) {
            throw MultiStorageException::missingConfig($this->diskName, $missing);
        }
    }

    /**
     * @throws MultiStorageException
     */
    protected function requireClass(string $class, string $package): void
    {
        if (! class_exists($class)) {
            throw MultiStorageException::missingAdapter($this->diskName, $package);
        }
    }

    /**
     * Wrap a Flysystem adapter as a Laravel filesystem that throws instead of returning false.
     */
    protected function wrap(FilesystemAdapter $adapter, array $config = []): Filesystem
    {
        $config += ['throw' => true];

        return new LaravelFilesystemAdapter(new Flysystem($adapter, $config), $adapter, $config);
    }

    /**
     * Backslashes count as separators, as Flysystem treats them.
     *
     * @throws MultiStorageException
     */
    private function refuseTraversal(string $path): void
    {
        if (in_array('..', explode('/', str_replace('\\', '/', $path)), true)) {
            throw new MultiStorageException("The path [{$path}] leaves its folder.");
        }
    }

    /**
     * Every failure a disk raises reaches the caller as one of this package's exceptions.
     *
     * @throws MultiStorageException
     */
    private function guard(string $action, string $path, Closure $operation): mixed
    {
        $preposition = $action === 'write' ? 'to' : 'on';

        try {
            return $operation();
        } catch (MultiStorageException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FileOperationFailed("Could not {$action} [{$path}] {$preposition} the [{$this->diskName}] disk: {$e->getMessage()}", 0, $e instanceof Exception ? $e : null);
        }
    }

    private function compressed(string $content): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: '';

        if (! in_array($mime, self::COMPRESSIBLE, true)) {
            return $content;
        }

        return ($this->compressor ?? app(ImageCompressor::class))->compress($content);
    }

    private function exif(string $content): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'laranail-multistorage-');

        try {
            file_put_contents($tmp, $content);

            return @exif_read_data($tmp) ?: [];
        } finally {
            @unlink($tmp);
        }
    }

    private function attempt(callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable) {
            return null;
        }
    }
}
