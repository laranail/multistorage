<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * A disk the host application already defines in config/filesystems.php — `local` unless the disk's
 * `disk` setting names another (`public`, or a disk of the application's own).
 *
 * Every operation is the template's. Until 2026-10 this class re-implemented each one against
 * Storage::disk() directly, and its retrieve() signature was incompatible with the template's, so the
 * class failed to load at all.
 */
class LocalStorageService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    public function __saveFile(string $path, mixed $content, bool $keepOriginalName = false): array
    {
        $directory = dirname($path);
        $filename = basename($path);

        // Generate a unique hashed name for the file
        $extension = File::extension($filename);
        $hashedName = Str::random(40) . ($extension ? '.' . $extension : '');

        if (! $keepOriginalName) {
            $finalPath = $directory . '/' . $hashedName;
        } else {
            // Use a loop to append a number to the filename if it already exists
            $finalPath = $path;
            $counter = 1;
            while ($this->exists($finalPath)) {
                $finalPath = $directory . '/' . File::name($filename) . '-' . $counter . ($extension ? '.' . $extension : '');
                $counter++;
            }
        }

        $this->filesystem()->put($this->path($finalPath), $content);

        return [
            'disk' => $this->diskName,
            'path' => $this->path($finalPath),
        ];
    }

    /**
     * Saves a file with a unique hashed name or retains its original name based on the option provided.
     *
     * @param string $path The path where the file is to be stored.
     * @param mixed $content The file content.
     * @param bool $keepOriginalName Whether to keep the file's original name.
     *
     * @return array The path of the saved file.
     */
    public function saveFile(string $path, mixed $content, bool $keepOriginalName = false, bool $overwriteIfExists = false, bool $deleteIfExists = false): array
    {
        $directory = dirname($path);
        $filename = basename($path);
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $finalPath = $path;

        if (! $keepOriginalName) {
            $hashedName = Str::random(40) . ($extension ? '.' . $extension : '');
            $finalPath = $directory . '/' . $hashedName;
        } elseif ($deleteIfExists && $this->exists($finalPath)) {
            $this->delete($finalPath);
        } elseif (! $overwriteIfExists) {
            $counter = 1;
            while ($this->exists($finalPath)) {
                $finalPath = $directory . '/' . pathinfo($filename, PATHINFO_FILENAME) . '-' . $counter . ($extension ? '.' . $extension : '');
                $counter++;
            }
        }

        $status = $this->filesystem()->put($this->path($finalPath), $content);

        return [
            'status' => $status,
            'disk'   => $this->diskName,
            'path'   => $this->path($finalPath),
        ];
    }

    protected function buildFilesystem(): Filesystem
    {
        return Storage::disk((string) $this->setting('disk', $this->diskName ?? 'local'));
    }
}
