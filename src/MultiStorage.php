<?php

namespace Simtabi\Laranail\MultiStorage;

use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Services\Disks\AmazonS3Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\BackblazeB2Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\BoxService;
use Simtabi\Laranail\MultiStorage\Services\Disks\FlareR2Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\ContaboService;
use Simtabi\Laranail\MultiStorage\Services\Disks\DigitalOceanSpacesService;
use Simtabi\Laranail\MultiStorage\Services\Disks\DropboxService;
use Simtabi\Laranail\MultiStorage\Services\Disks\GoogleDriveService;
use Simtabi\Laranail\MultiStorage\Services\Disks\IDriveE2Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\LocalStorageService;
use Simtabi\Laranail\MultiStorage\Services\Disks\MicrosoftOneDriveService;
use Simtabi\Laranail\MultiStorage\Services\Disks\StorjService;
use Simtabi\Laranail\MultiStorage\Services\Disks\WasabiService;
use Simtabi\Laranail\MultiStorage\Traits\ServiceConfigTrait;

class MultiStorage
{

    use ServiceConfigTrait;

    private MultiStorageInterface $storageService;
    protected MultiStorageDiskEnum $diskName;

    /**
     * @throws MultiStorageException
     */
    public function __construct(?MultiStorageDiskEnum $diskName = null)

    {
        // Dynamically select the storage service based on the disk
        $this->diskName       = $diskName;
        $this->storageService = match ($diskName) {
            MultiStorageDiskEnum::LOCAL_DISK          => new LocalStorageService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::CLOUDFLARE_R2       => new FlareR2Service(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::CONTABO             => new ContaboService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::BACKBLAZE_B2        => new BackblazeB2Service(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::IDRIVE_E2           => new IDriveE2Service(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::STORJ               => new StorjService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::WASABI              => new WasabiService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::AMAZON_S3           => new AmazonS3Service(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::GOOGLE_DRIVE        => new GoogleDriveService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::BOX                 => new BoxService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::MICROSOFT_ONEDRIVE  => new MicrosoftOneDriveService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::DROPBOX             => new DropboxService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),
            MultiStorageDiskEnum::DIGITALOCEAN_SPACES => new DigitalOceanSpacesService(config: $this->fetchServiceConfig($diskName), diskName: $diskName),

            default                                   => throw new MultiStorageException("Unsupported disk: {$diskName->value}"),
        };

    }

    /**
     * @return MultiStorageInterface
     */
    public function getService(): MultiStorageInterface
    {
        return $this->storageService;
    }

}