<?php

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

class LocalStorageService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    public function upload(string $path, mixed $content): static
    {
        Storage::disk($this->diskName)->put($path, $content);
        return $this;
    }

    public function delete(string $path): static
    {
        Storage::disk($this->diskName)->delete($path);
        return $this;
    }

    public function rename(string $from, string $to): static
    {
        Storage::disk($this->diskName)->move($from, $to);
        return $this;
    }

    public function retrieve(string $path): mixed
    {
        if (Storage::disk($this->diskName)->exists($path)) {
            return Storage::disk($this->diskName)->get($path);
        }
        return null;
    }

    public function exists(string $path): bool
    {
        return Storage::disk($this->diskName)->exists($path);
    }

    public function update(string $path, mixed $content): static
    {
        // The update process is essentially the same as uploading for local files.
        Storage::disk($this->diskName)->put($path, $content);
        return $this;
    }

    public function copy(string $from, string $to): static
    {
        Storage::disk($this->diskName)->copy($from, $to);
        return $this;
    }

    public function move(string $from, string $to): static
    {
        Storage::disk($this->diskName)->move($from, $to);
        return $this;
    }

    public function fetchFileInfo(string $path): array
    {
        $fileInfo = [];
        if ($this->exists($path)) {
            $fullPath = Storage::disk($this->diskName)->path($path);
            $fileInfo['size'] = Storage::disk($this->diskName)->size($path);
            $fileInfo['last_modified'] = Storage::disk($this->diskName)->lastModified($path);
            $fileInfo['mimetype'] = File::mimeType($fullPath);

            // Handling EXIF data if the file is an image
            if (str_starts_with($fileInfo['mimetype'], 'image/')) {
                $exifData = @exif_read_data($fullPath);
                $fileInfo['exif'] = $exifData ? $exifData : [];
            }
        }
        return $fileInfo;
    }


    /**
     * Saves a file with a unique hashed name or retains its original name based on the option provided.
     *
     * @param string $path The path where the file is to be stored.
     * @param mixed $content The file content.
     * @param bool $keepOriginalName Whether to keep the file's original name.
     * @return array The path of the saved file.
     */
    public function saveFile(string $path, mixed $content, bool $keepOriginalName = false, bool $overwriteIfExists = false, bool $deleteIfExists = false): array
    {
        $directory = dirname($path);
        $filename  = basename($path);
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $finalPath = $path;

        if (!$keepOriginalName) {
            $hashedName = Str::random(40) . ($extension ? '.' . $extension : '');
            $finalPath  = $directory . '/' . $hashedName;
        } else if ($deleteIfExists && Storage::disk($this->diskName)->exists($finalPath)) {
            Storage::disk($this->diskName)->delete($finalPath);
        } else if (!$overwriteIfExists) {
            $counter = 1;
            while (Storage::disk($this->diskName)->exists($finalPath)) {
                $finalPath = $directory . '/' . pathinfo($filename, PATHINFO_FILENAME) . '-' . $counter . ($extension ? '.' . $extension : '');
                $counter++;
            }
        }

        $status = Storage::disk($this->diskName)->put($finalPath, $content);

        return [
            'status' => $status,
            'disk'   => $this->diskName,
            'path'   => $finalPath,
        ];
    }


    public function __saveFile(string $path, mixed $content, bool $keepOriginalName = false): array
    {
        $directory = dirname($path);
        $filename  = basename($path);

        // Generate a unique hashed name for the file
        $extension  = File::extension($filename);
        $hashedName = Str::random(40) . ($extension ? '.' . $extension : '');

        if (!$keepOriginalName) {
            $finalPath = $directory . '/' . $hashedName;
        } else {
            // Use a loop to append a number to the filename if it already exists
            $finalPath = $path;
            $counter   = 1;
            while (Storage::disk($this->diskName)->exists($finalPath)) {
                $finalPath = $directory . '/' . File::name($filename) . '-' . $counter . ($extension ? '.' . $extension : '');
                $counter++;
            }
        }

        Storage::disk($this->diskName)->put($finalPath, $content);

        return [
            'disk' => $this->diskName,
            'path' => $finalPath,
        ];
    }

}