<?php

namespace Simtabi\Laranail\MultiStorage\Contracts;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

interface MultiStorageInterface
{

    public function setFolder(string $folderName): static;
    public function getFolder(): ?string;
    public function getRootFolderName(): ?string;

    public function setDisk(MultiStorageDiskEnum $diskName): static;

    public function upload(string $path, mixed $content): static;

    public function update(string $path, mixed $content): static;

    public function delete(string $path): static;

    public function rename(string $from, string $to): static;

    public function retrieve(string $path): static;

    public function exists(string $path): bool;

    /**
     * Copies a file from one location to another, potentially across different services.
     *
     * @param string $from Path to the source file.
     * @param string $to Path to the destination file, including the destination service.
     */
    public function copy(string $from, string $to);

    /**
     * Moves a file from one location to another, potentially across different services.
     * This is often a copy followed by a delete operation.
     *
     * @param string $from Path to the source file.
     * @param string $to Path to the destination file, including the destination service.
     */
    public function move(string $from, string $to);

    /**
     * Fetches file metadata including attributes and EXIF data, if applicable.
     *
     * @param string $path The file path.
     * @return array File metadata.
     */
    public function fetchFileInfo(string $path): array;

}