<?php

namespace Simtabi\Laranail\MultiStorage\Services;

use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Traits\ServiceConfigTrait;

abstract class MultiStorageServiceTemplate implements MultiStorageInterface
{
    use ServiceConfigTrait;

    protected string $diskName;
    protected ?string $rootFolderName = null;
    protected array  $config;

    protected object|null $client;
    protected string $bucket;

    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        $this->config = $config;

        if ($diskName) {
            $this->setDisk(diskName: $diskName);
        }
    }

    public function setFolder(?string $folderName = null): static
    {
        if (empty($folderName)) {
            $folderName = $this->getRootFolderName();
            $folderName = (!empty($folderName) ? $folderName . '/' : '');
        }

        $this->rootFolderName = $folderName;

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

    public function upload(string $path, mixed $content): static
    {
        // Implement cloud-specific upload logic in subclasses
        return $this;
    }

    public function update(string $path, mixed $content): static
    {
        // Implement cloud-specific update logic in subclasses, if different from upload
        return $this;
    }

    public function delete(string $path): static
    {
        // Implement cloud-specific delete logic in subclasses
        return $this;
    }

    public function rename(string $from, string $to): static
    {
        // Implement cloud-specific rename logic in subclasses
        // This might involve copying the file to the new path and deleting the old one
        return $this;
    }

    public function retrieve(string $path): static
    {
        // Implement cloud-specific retrieve logic in subclasses
        // This should return the content of the file
    }

    public function exists(string $path): bool
    {
        // Implement cloud-specific exists logic in subclasses
        // This method checks if a file exists at the given path
    }

    public function copy(string $from, string $to): static
    {

    }

    public function move(string $from, string $to): static
    {

    }



    public function fetchFileInfo(string $path): array
    {
        $fetchFileProperties = function (string $path) {
            // Placeholder for fetching additional file properties
        };

        $fetchExifData = function (string $path) {
            // Fetch EXIF data for the file, if applicable and available
            // Placeholder for implementation
        };

        $fetchBasicMetadata = function (string $path) {
            // Placeholder for fetching basic file metadata like size and MIME type
            // Implementation will vary based on the storage service
        };

        $isImage = function (string $mimeType) {
            // Determine if the file is an image based on its MIME type
            return str_starts_with($mimeType, 'image/');
        };

        $info = $fetchBasicMetadata($path);

        if ($isImage($info['mimetype'])) {
            $info['exif'] = $fetchExifData($path);
        }

        // Merge in any additional properties specific to the file or storage service
        $info['properties'] = $fetchFileProperties($path);

        return $info;
    }

    /**
     * Checks if a given path is a remote URL or a local path.
     *
     * @param string $path The path to check.
     * @return bool True if the path is remote, false if it's local.
     */
    public function isPathRemote(string $path): bool
    {
        return filter_var($path, FILTER_VALIDATE_URL) !== false;
    }

}