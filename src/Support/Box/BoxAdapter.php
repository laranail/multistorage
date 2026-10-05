<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support\Box;

use Closure;
use Throwable;
use RuntimeException;
use League\Flysystem\Config;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use League\Flysystem\FileAttributes;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\DirectoryAttributes;
use Illuminate\Http\Client\PendingRequest;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToRetrieveMetadata;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;

/**
 * A Flysystem adapter over the Box Content API.
 *
 * No maintained Flysystem 3 adapter for Box exists (the most-installed candidate had 126 installs when
 * this was written, 2026-10), so the package carries its own. Box addresses items by id, not path, so
 * every path is resolved by walking folders from the configured root folder; listings are cached per
 * folder and dropped on any write.
 *
 * Box has no public/private visibility per file: setVisibility() and visibility() throw, as Flysystem
 * expects of a store without the concept. Uploads use the single-request endpoint, which Box limits to
 * 50 MB.
 */
final class BoxAdapter implements FilesystemAdapter
{
    public const string API = 'https://api.box.com/2.0';

    public const string UPLOAD = 'https://upload.box.com/api/2.0';

    private const int PAGE = 1000;

    /** @var array<string, list<array<string, mixed>>> folder id => its entries */
    private array $listings = [];

    /**
     * @param Closure(): string $token returns a valid access token
     */
    public function __construct(
        private readonly Factory $http,
        private readonly Closure $token,
        private readonly string $rootFolderId = '0',
        private readonly ExtensionMimeTypeDetector $mimeTypes = new ExtensionMimeTypeDetector,
    ) {}

    public function fileExists(string $path): bool
    {
        return ($this->find($path)['type'] ?? null) === 'file';
    }

    public function directoryExists(string $path): bool
    {
        return trim($path, '/') === '' || ($this->find($path)['type'] ?? null) === 'folder';
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $existing = $this->find($path);
        $name = basename($path);

        try {
            $parent = $this->ensureFolder(dirname($path));

            $request = $this->request()->attach('attributes', (string) json_encode(
                $existing === null ? ['name' => $name, 'parent' => ['id' => $parent]] : ['name' => $name],
            ));

            $response = $request->attach('file', $contents, $name)->post(
                $existing === null ? self::UPLOAD . '/files/content' : self::UPLOAD . "/files/{$existing['id']}/content",
            );
        } catch (RuntimeException $e) {
            throw UnableToWriteFile::atLocation($path, $e->getMessage(), $e);
        }

        $this->failUnless($response, fn (string $why) => UnableToWriteFile::atLocation($path, $why));
        $this->listings = [];
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        $id = $this->idOf($path, 'file') ?? throw UnableToReadFile::fromLocation($path, 'file not found');

        $response = $this->request()->get(self::API . "/files/{$id}/content");

        $this->failUnless($response, fn (string $why) => UnableToReadFile::fromLocation($path, $why));

        return $response->body();
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        $id = $this->idOf($path, 'file');

        if ($id === null) {
            return;
        }

        $response = $this->request()->delete(self::API . "/files/{$id}");

        $this->failUnless($response, fn (string $why) => UnableToDeleteFile::atLocation($path, $why));
        $this->listings = [];
    }

    public function deleteDirectory(string $path): void
    {
        $id = $this->idOf($path, 'folder');

        if ($id === null) {
            return;
        }

        $response = $this->request()->delete(self::API . "/folders/{$id}?recursive=true");

        $this->failUnless($response, fn (string $why) => UnableToDeleteDirectory::atLocation($path, $why));
        $this->listings = [];
    }

    public function createDirectory(string $path, Config $config): void
    {
        try {
            $this->ensureFolder($path);
        } catch (RuntimeException $e) {
            throw UnableToCreateDirectory::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation($path, 'Box has no per-file visibility.');
    }

    public function visibility(string $path): FileAttributes
    {
        throw UnableToRetrieveMetadata::visibility($path, 'Box has no per-file visibility.');
    }

    public function mimeType(string $path): FileAttributes
    {
        $this->idOf($path, 'file') ?? throw UnableToRetrieveMetadata::mimeType($path, 'file not found');

        $mime = $this->mimeTypes->detectMimeTypeFromPath($path)
            ?? throw UnableToRetrieveMetadata::mimeType($path, 'unknown extension');

        return new FileAttributes($path, mimeType: $mime);
    }

    public function lastModified(string $path): FileAttributes
    {
        $item = $this->find($path);

        if (($item['type'] ?? null) !== 'file') {
            throw UnableToRetrieveMetadata::lastModified($path, 'file not found');
        }

        return new FileAttributes($path, lastModified: $this->timestamp($item));
    }

    public function fileSize(string $path): FileAttributes
    {
        $item = $this->find($path);

        if (($item['type'] ?? null) !== 'file') {
            throw UnableToRetrieveMetadata::fileSize($path, 'file not found');
        }

        return new FileAttributes($path, fileSize: (int) ($item['size'] ?? 0));
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $base = trim($path, '/');
        $id = $base === '' ? $this->rootFolderId : $this->idOf($base, 'folder');

        if ($id === null) {
            return;
        }

        foreach ($this->entries($id) as $entry) {
            $child = ltrim($base . '/' . $entry['name'], '/');

            if ($entry['type'] === 'folder') {
                yield new DirectoryAttributes($child, lastModified: $this->timestamp($entry));

                if ($deep) {
                    yield from $this->listContents($child, true);
                }
            } elseif ($entry['type'] === 'file') {
                yield new FileAttributes($child, (int) ($entry['size'] ?? 0), lastModified: $this->timestamp($entry));
            }
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $id = $this->idOf($source, 'file') ?? throw UnableToMoveFile::fromLocationTo($source, $destination);

        try {
            $parent = $this->ensureFolder(dirname($destination));
        } catch (RuntimeException $e) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $e);
        }

        $response = $this->request()->put(self::API . "/files/{$id}", [
            'name'   => basename($destination),
            'parent' => ['id' => $parent],
        ]);

        $this->failUnless($response, fn () => UnableToMoveFile::fromLocationTo($source, $destination));
        $this->listings = [];
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $id = $this->idOf($source, 'file') ?? throw UnableToCopyFile::fromLocationTo($source, $destination);

        try {
            $parent = $this->ensureFolder(dirname($destination));
        } catch (RuntimeException $e) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $e);
        }

        $response = $this->request()->post(self::API . "/files/{$id}/copy", [
            'name'   => basename($destination),
            'parent' => ['id' => $parent],
        ]);

        $this->failUnless($response, fn () => UnableToCopyFile::fromLocationTo($source, $destination));
        $this->listings = [];
    }

    private function request(): PendingRequest
    {
        return $this->http->withToken(($this->token)())->acceptJson();
    }

    /**
     * The item at a path, or null.
     *
     * @return array<string, mixed>|null
     */
    private function find(string $path): ?array
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn (string $s): bool => $s !== '' && $s !== '.'));

        if ($segments === []) {
            return ['type' => 'folder', 'id' => $this->rootFolderId];
        }

        $folder = $this->rootFolderId;
        $item = null;

        foreach ($segments as $i => $segment) {
            $item = null;

            foreach ($this->entries($folder) as $entry) {
                if ($entry['name'] === $segment) {
                    $item = $entry;
                    break;
                }
            }

            if ($item === null || ($i < count($segments) - 1 && $item['type'] !== 'folder')) {
                return null;
            }

            $folder = (string) $item['id'];
        }

        return $item;
    }

    private function idOf(string $path, string $type): ?string
    {
        $item = $this->find($path);

        return ($item['type'] ?? null) === $type ? (string) $item['id'] : null;
    }

    /**
     * The id of the folder at a path, creating any folder along it that is missing.
     */
    private function ensureFolder(string $path): string
    {
        $folder = $this->rootFolderId;

        foreach (array_filter(explode('/', trim($path, '/')), static fn (string $s): bool => $s !== '' && $s !== '.') as $segment) {
            $next = null;

            foreach ($this->entries($folder) as $entry) {
                if ($entry['name'] === $segment && $entry['type'] === 'folder') {
                    $next = (string) $entry['id'];
                    break;
                }
            }

            if ($next === null) {
                $response = $this->request()->post(self::API . '/folders', [
                    'name'   => $segment,
                    'parent' => ['id' => $folder],
                ]);

                if (! $response->successful()) {
                    throw new RuntimeException("could not create folder [{$segment}]: " . $this->reason($response));
                }

                $next = (string) $response->json('id');
                unset($this->listings[$folder]);
            }

            $folder = $next;
        }

        return $folder;
    }

    /**
     * Every entry in a folder, across pages.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(string $folderId): array
    {
        if (isset($this->listings[$folderId])) {
            return $this->listings[$folderId];
        }

        $entries = [];
        $offset = 0;

        do {
            $response = $this->request()->get(self::API . "/folders/{$folderId}/items", [
                'fields' => 'id,type,name,size,modified_at',
                'limit'  => self::PAGE,
                'offset' => $offset,
            ]);

            if ($response->status() === 404) {
                return $this->listings[$folderId] = [];
            }

            if (! $response->successful()) {
                throw new RuntimeException("could not list folder [{$folderId}]: " . $this->reason($response));
            }

            $page = (array) $response->json('entries', []);
            $entries = [...$entries, ...$page];
            $offset += count($page);
        } while ($page !== [] && $offset < (int) $response->json('total_count', 0));

        return $this->listings[$folderId] = $entries;
    }

    /**
     * @param Closure(string): Throwable $failure
     */
    private function failUnless(Response $response, Closure $failure): void
    {
        if (! $response->successful()) {
            throw $failure($this->reason($response));
        }
    }

    private function reason(Response $response): string
    {
        return (string) ($response->json('message') ?? $response->json('code') ?? 'HTTP ' . $response->status());
    }

    /** @param array<string, mixed> $item */
    private function timestamp(array $item): ?int
    {
        $time = isset($item['modified_at']) ? strtotime((string) $item['modified_at']) : false;

        return $time === false ? null : $time;
    }
}
