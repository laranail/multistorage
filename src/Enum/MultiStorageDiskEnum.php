<?php

namespace Simtabi\Laranail\MultiStorage\Enum;

enum MultiStorageDiskEnum: string
{

    case LOCAL_DISK          = 'local';

    case CLOUDFLARE_R2       = 'cloudflare_r2';

    case CONTABO             = 'contabo';

    case BACKBLAZE_B2        = 'backblaze_b2';

    case IDRIVE_E2           = 'idrive_e2';

    case STORJ               = 'storj';

    case WASABI              = 'wasabi';

    case AMAZON_S3           = 'amazon_s3';

    case GOOGLE_DRIVE        = 'google_drive';

    case BOX                 = 'box';

    case MICROSOFT_ONEDRIVE  = 'onedrive';

    case DROPBOX             = 'dropbox';

    case BUNNY               = 'bunny';

    case DIGITALOCEAN_SPACES = 'digitalocean_spaces';

    case MINIO               = 'minio';

    case HETZNER             = 'hetzner';

    case LINODE              = 'linode';

    case SCALEWAY            = 'scaleway';

    case VULTR               = 'vultr';

    case OVHCLOUD            = 'ovhcloud';

    case S3_COMPATIBLE       = 's3_compatible';

    case GOOGLE_CLOUD_STORAGE = 'google_cloud_storage';

    case AZURE_BLOB          = 'azure_blob';

    case FTP                 = 'ftp';

    case SFTP                = 'sftp';

    /** The provider's display name. */
    public function label(): string
    {
        return match ($this) {
            self::LOCAL_DISK           => 'Local',
            self::CLOUDFLARE_R2        => 'Cloudflare R2',
            self::CONTABO              => 'Contabo Object Storage',
            self::BACKBLAZE_B2         => 'Backblaze B2',
            self::IDRIVE_E2            => 'iDrive e2',
            self::STORJ                => 'Storj',
            self::WASABI               => 'Wasabi',
            self::AMAZON_S3            => 'Amazon S3',
            self::GOOGLE_DRIVE         => 'Google Drive',
            self::BOX                  => 'Box',
            self::MICROSOFT_ONEDRIVE   => 'Microsoft OneDrive',
            self::DROPBOX              => 'Dropbox',
            self::BUNNY                => 'Bunny Storage',
            self::DIGITALOCEAN_SPACES  => 'DigitalOcean Spaces',
            self::MINIO                => 'MinIO',
            self::HETZNER              => 'Hetzner Object Storage',
            self::LINODE               => 'Akamai (Linode) Object Storage',
            self::SCALEWAY             => 'Scaleway Object Storage',
            self::VULTR                => 'Vultr Object Storage',
            self::OVHCLOUD             => 'OVHcloud Object Storage',
            self::S3_COMPATIBLE        => 'S3-compatible',
            self::GOOGLE_CLOUD_STORAGE => 'Google Cloud Storage',
            self::AZURE_BLOB           => 'Azure Blob Storage',
            self::FTP                  => 'FTP',
            self::SFTP                 => 'SFTP',
        };
    }

    public function test()
    {

    }
}
