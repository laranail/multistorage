<?php

namespace Simtabi\Laranail\MultiStorage;

use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Services\Disks\AmazonS3Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\AzureBlobService;
use Simtabi\Laranail\MultiStorage\Services\Disks\BackblazeB2Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\BoxService;
use Simtabi\Laranail\MultiStorage\Services\Disks\BunnyService;
use Simtabi\Laranail\MultiStorage\Services\Disks\FlareR2Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\ContaboService;
use Simtabi\Laranail\MultiStorage\Services\Disks\DigitalOceanSpacesService;
use Simtabi\Laranail\MultiStorage\Services\Disks\DropboxService;
use Simtabi\Laranail\MultiStorage\Services\Disks\FtpService;
use Simtabi\Laranail\MultiStorage\Services\Disks\GoogleCloudStorageService;
use Simtabi\Laranail\MultiStorage\Services\Disks\GoogleDriveService;
use Simtabi\Laranail\MultiStorage\Services\Disks\HetznerService;
use Simtabi\Laranail\MultiStorage\Services\Disks\IDriveE2Service;
use Simtabi\Laranail\MultiStorage\Services\Disks\LinodeService;
use Simtabi\Laranail\MultiStorage\Services\Disks\LocalStorageService;
use Simtabi\Laranail\MultiStorage\Services\Disks\MicrosoftOneDriveService;
use Simtabi\Laranail\MultiStorage\Services\Disks\MinioService;
use Simtabi\Laranail\MultiStorage\Services\Disks\OvhcloudService;
use Simtabi\Laranail\MultiStorage\Services\Disks\S3CompatibleCustomService;
use Simtabi\Laranail\MultiStorage\Services\Disks\ScalewayService;
use Simtabi\Laranail\MultiStorage\Services\Disks\SftpService;
use Simtabi\Laranail\MultiStorage\Services\Disks\StorjService;
use Simtabi\Laranail\MultiStorage\Services\Disks\VultrService;
use Simtabi\Laranail\MultiStorage\Services\Disks\WasabiService;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;
use Simtabi\Laranail\MultiStorage\Traits\ServiceConfigTrait;

class MultiStorage
{

    use ServiceConfigTrait;

    private MultiStorageInterface $storageService;
    protected MultiStorageDiskEnum $diskName;

    /**
     * @param MultiStorageDiskEnum|null $diskName null uses laranail.multistorage.services.default
     *
     * @throws MultiStorageException
     */
    public function __construct(?MultiStorageDiskEnum $diskName = null)
    {
        $diskName ??= $this->defaultDisk();

        $this->diskName       = $diskName;
        $this->storageService = self::serviceFor($diskName, $this->fetchServiceConfig($diskName));
    }

    /**
     * The service class for a disk. An exhaustive match: a case without an arm is an
     * UnhandledMatchError the first time it is used, and DiskRegistryTest fails on it first.
     *
     * @return class-string<MultiStorageServiceTemplate>
     */
    public static function serviceClass(MultiStorageDiskEnum $disk): string
    {
        return match ($disk) {
            MultiStorageDiskEnum::LOCAL_DISK           => LocalStorageService::class,
            MultiStorageDiskEnum::CLOUDFLARE_R2        => FlareR2Service::class,
            MultiStorageDiskEnum::CONTABO              => ContaboService::class,
            MultiStorageDiskEnum::BACKBLAZE_B2         => BackblazeB2Service::class,
            MultiStorageDiskEnum::IDRIVE_E2            => IDriveE2Service::class,
            MultiStorageDiskEnum::STORJ                => StorjService::class,
            MultiStorageDiskEnum::WASABI               => WasabiService::class,
            MultiStorageDiskEnum::AMAZON_S3            => AmazonS3Service::class,
            MultiStorageDiskEnum::GOOGLE_DRIVE         => GoogleDriveService::class,
            MultiStorageDiskEnum::BOX                  => BoxService::class,
            MultiStorageDiskEnum::MICROSOFT_ONEDRIVE   => MicrosoftOneDriveService::class,
            MultiStorageDiskEnum::DROPBOX              => DropboxService::class,
            MultiStorageDiskEnum::BUNNY                => BunnyService::class,
            MultiStorageDiskEnum::DIGITALOCEAN_SPACES  => DigitalOceanSpacesService::class,
            MultiStorageDiskEnum::MINIO                => MinioService::class,
            MultiStorageDiskEnum::HETZNER              => HetznerService::class,
            MultiStorageDiskEnum::LINODE               => LinodeService::class,
            MultiStorageDiskEnum::SCALEWAY             => ScalewayService::class,
            MultiStorageDiskEnum::VULTR                => VultrService::class,
            MultiStorageDiskEnum::OVHCLOUD             => OvhcloudService::class,
            MultiStorageDiskEnum::S3_COMPATIBLE        => S3CompatibleCustomService::class,
            MultiStorageDiskEnum::GOOGLE_CLOUD_STORAGE => GoogleCloudStorageService::class,
            MultiStorageDiskEnum::AZURE_BLOB           => AzureBlobService::class,
            MultiStorageDiskEnum::FTP                  => FtpService::class,
            MultiStorageDiskEnum::SFTP                 => SftpService::class,
        };
    }

    /**
     * A service for a disk, from a given config entry rather than the application's config.
     */
    public static function serviceFor(MultiStorageDiskEnum $disk, array $config): MultiStorageServiceTemplate
    {
        $class = self::serviceClass($disk);

        return new $class(config: $config, diskName: $disk);
    }

    /**
     * A service for another disk, read from the application's config.
     *
     * @throws MultiStorageException
     */
    public function disk(MultiStorageDiskEnum|string $disk): MultiStorageServiceTemplate
    {
        $disk = $disk instanceof MultiStorageDiskEnum
            ? $disk
            : (MultiStorageDiskEnum::tryFrom($disk) ?? throw MultiStorageException::unsupportedDisk($disk));

        return self::serviceFor($disk, $this->fetchServiceConfig($disk));
    }

    /**
     * @return MultiStorageInterface
     */
    public function getService(): MultiStorageInterface
    {
        return $this->storageService;
    }

    /**
     * @throws MultiStorageException
     */
    private function defaultDisk(): MultiStorageDiskEnum
    {
        $default = $this->fetchAllConfigs()['services']['default'] ?? MultiStorageDiskEnum::LOCAL_DISK->value;

        if ($default instanceof MultiStorageDiskEnum) {
            return $default;
        }

        return MultiStorageDiskEnum::tryFrom((string) $default) ?? throw MultiStorageException::unsupportedDisk((string) $default);
    }

}
