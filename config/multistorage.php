<?php

declare(strict_types=1);

use Simtabi\Laranail\MimeTypes\Enum\MimeType;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

// Every disk reads LARANAIL_MULTISTORAGE_* environment variables. TINIFY_API_KEY, KABATI_FOLDER and
// the DO_* names are still read as fallbacks, so an existing .env keeps working.

return [
    'tinify_key' => env('LARANAIL_MULTISTORAGE_TINIFY_KEY', env('TINIFY_API_KEY', '')),

    'root_folder_name' => env('LARANAIL_MULTISTORAGE_ROOT_FOLDER', env('KABATI_FOLDER', 'kabati')),

    // Defaults every UploadProfile starts from. A profile may override any of them per use.
    'uploads' => [
        'defaults' => [
            'disk'             => null, // null uses services.default
            'folder'           => 'uploads',
            'allowedMimeTypes' => [
                MimeType::IMAGE_JPEG->value, MimeType::IMAGE_PNG->value, MimeType::IMAGE_GIF->value, MimeType::IMAGE_WEBP->value, MimeType::IMAGE_AVIF->value,
                MimeType::APPLICATION_PDF->value, MimeType::TEXT_PLAIN->value, MimeType::TEXT_CSV->value, MimeType::APPLICATION_ZIP->value,
                MimeType::VIDEO_MP4->value, MimeType::VIDEO_WEBM->value, MimeType::VIDEO_QUICKTIME->value, MimeType::AUDIO_MPEG->value, MimeType::AUDIO_MP4->value, MimeType::AUDIO_OGG->value,
                MimeType::APPLICATION_VND_OPENXMLFORMATS_OFFICEDOCUMENT_WORDPROCESSINGML_DOCUMENT->value,
                MimeType::APPLICATION_VND_OPENXMLFORMATS_OFFICEDOCUMENT_SPREADSHEETML_SHEET->value,
                MimeType::APPLICATION_VND_OPENXMLFORMATS_OFFICEDOCUMENT_PRESENTATIONML_PRESENTATION->value,
            ],
            'blockedExtensions' => [
                'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar', 'pht',
                'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'exe', 'dll', 'com', 'bat', 'cmd', 'msi', 'scr',
                'jar', 'jsp', 'asp', 'aspx', 'htaccess', 'htm', 'html', 'xhtml', 'svg', 'svgz', 'js', 'mjs',
            ],
            'maxSize'        => 100 * 1024 * 1024,
            'minSize'        => 1,
            'partSize'       => 10 * 1024 * 1024,
            'concurrency'    => 4,
            'urlTtl'         => 900,
            'ttl'            => 86400,
            'maxImagePixels' => 50_000_000,
            'visibility'     => 'private',
            'checksum'       => false,
            'maxFiles'       => 20, // per grant, counted in the cache; null for no limit
            'queued'         => false, // verify direct and chunked uploads in a job instead of in the request
            'chunkSize'      => 2 * 1024 * 1024, // chunked uploads; keep within upload_max_filesize
        ],
        // The job behind queued profiles. The queue connection's retry_after must exceed the timeout.
        'verify' => [
            'connection' => env('LARANAIL_MULTISTORAGE_VERIFY_CONNECTION'),
            'queue'      => env('LARANAIL_MULTISTORAGE_VERIFY_QUEUE'),
            'timeout'    => env('LARANAIL_MULTISTORAGE_VERIFY_TIMEOUT', 900),
            // If no worker picks a job up in this many seconds, the request checks the file itself. 0 waits for ever.
            'fallback_after' => env('LARANAIL_MULTISTORAGE_VERIFY_FALLBACK_AFTER', 60),
        ],
        // Chunked uploads wait on the destination disk. Name a Laravel disk to keep them elsewhere,
        // for instance when the destination is slow to read back.
        'chunks' => [
            'disk' => env('LARANAIL_MULTISTORAGE_CHUNK_DISK'),
        ],
        // Removes abandoned uploads daily through Laravel's scheduler.
        'prune' => env('LARANAIL_MULTISTORAGE_PRUNE', true),
        // The most files the batch route takes in one request.
        'batch' => 20,
        // Mail this address when an upload is refused for one of these reasons, at most once per
        // reason every `every` seconds. Listen to UploadRefused for anything else.
        'alerts' => [
            'mail'    => env('LARANAIL_MULTISTORAGE_ALERT_MAIL'),
            'reasons' => ['malware'],
            'every'   => 600,
        ],
        // Set an address to have every upload scanned by ClamAV: tcp://127.0.0.1:3310 or
        // unix:///var/run/clamav/clamd.ctl. A scanner that cannot answer refuses the upload.
        'clamav' => [
            'address' => env('LARANAIL_MULTISTORAGE_CLAMAV'),
            'timeout' => env('LARANAIL_MULTISTORAGE_CLAMAV_TIMEOUT', 30),
        ],
    ],

    // The JSON API the browser clients talk to. Off until you turn it on. For a token API, set the
    // middleware to e.g. ['api', 'auth:sanctum', 'throttle:600,1'].
    'http' => [
        'enabled'             => env('LARANAIL_MULTISTORAGE_HTTP', false),
        'prefix'              => 'laranail/multistorage',
        'upload_middleware'   => ['web', 'auth', 'throttle:600,1'],
        'download_middleware' => ['web', 'auth', 'throttle:120,1'],
    ],

    'services' => [
        'default' => env('LARANAIL_MULTISTORAGE_DEFAULT', MultiStorageDiskEnum::LOCAL_DISK->value),
        'all'     => [
            MultiStorageDiskEnum::LOCAL_DISK->value => [
                'name'   => 'Local',
                'url'    => 'https://laravel.com/docs/filesystem',
                'config' => [
                    'disk' => env('LARANAIL_MULTISTORAGE_LOCAL_DISK', 'local'),
                ],
            ],
            MultiStorageDiskEnum::AMAZON_S3->value => [
                'name'   => 'Amazon S3',
                'url'    => 'https://aws.amazon.com/s3/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_S3_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_S3_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_S3_REGION', 'us-east-1'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_S3_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_S3_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_S3_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_S3_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_S3_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_S3_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::CLOUDFLARE_R2->value => [
                'name'   => 'Cloudflare R2',
                'url'    => 'https://www.cloudflare.com/developer-platform/r2/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_R2_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_R2_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_R2_REGION', 'auto'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_R2_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_R2_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_R2_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_R2_ROOT'),
                    'account_id'              => env('LARANAIL_MULTISTORAGE_R2_ACCOUNT_ID'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_R2_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_R2_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::CONTABO->value => [
                'name'   => 'Contabo Object Storage',
                'url'    => 'https://contabo.com/en/object-storage/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_CONTABO_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_CONTABO_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_CONTABO_REGION', 'eu2'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_CONTABO_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_CONTABO_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_CONTABO_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_CONTABO_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_CONTABO_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_CONTABO_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::BACKBLAZE_B2->value => [
                'name'   => 'Backblaze B2',
                'url'    => 'https://www.backblaze.com/cloud-storage',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_B2_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_B2_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_B2_REGION'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_B2_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_B2_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_B2_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_B2_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_B2_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_B2_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::IDRIVE_E2->value => [
                'name'   => 'iDrive e2',
                'url'    => 'https://www.idrive.com/s3-storage-e2/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_REGION'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_IDRIVE_E2_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::STORJ->value => [
                'name'   => 'Storj',
                'url'    => 'https://www.storj.io/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_STORJ_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_STORJ_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_STORJ_REGION', 'us1'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_STORJ_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_STORJ_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_STORJ_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_STORJ_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_STORJ_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_STORJ_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::WASABI->value => [
                'name'   => 'Wasabi',
                'url'    => 'https://wasabi.com/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_WASABI_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_WASABI_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_WASABI_REGION', 'us-east-1'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_WASABI_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_WASABI_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_WASABI_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_WASABI_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_WASABI_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_WASABI_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::DIGITALOCEAN_SPACES->value => [
                'name'   => 'DigitalOcean Spaces',
                'url'    => 'https://www.digitalocean.com/products/spaces',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_DO_KEY', env('DO_ACCESS_KEY_ID')),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_DO_SECRET', env('DO_SECRET_ACCESS_KEY')),
                    'region'                  => env('LARANAIL_MULTISTORAGE_DO_REGION', env('DO_DEFAULT_REGION')),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_DO_BUCKET', env('DO_BUCKET')),
                    'cdn_endpoint'            => env('LARANAIL_MULTISTORAGE_DO_CDN_ENDPOINT', env('DO_CDN_ENDPOINT')),
                    'url'                     => env('LARANAIL_MULTISTORAGE_DO_URL', env('DO_URL')),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_DO_ENDPOINT', env('DO_ENDPOINT')),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_DO_PATH_STYLE', env('DO_USE_PATH_STYLE_ENDPOINT', false)),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_DO_VISIBILITY', env('DO_VISIBILITY')),
                ],
            ],
            MultiStorageDiskEnum::MINIO->value => [
                'name'   => 'MinIO',
                'url'    => 'https://min.io/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_MINIO_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_MINIO_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_MINIO_REGION'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_MINIO_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_MINIO_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_MINIO_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_MINIO_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_MINIO_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_MINIO_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::HETZNER->value => [
                'name'   => 'Hetzner Object Storage',
                'url'    => 'https://www.hetzner.com/storage/object-storage/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_HETZNER_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_HETZNER_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_HETZNER_REGION', 'fsn1'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_HETZNER_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_HETZNER_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_HETZNER_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_HETZNER_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_HETZNER_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_HETZNER_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::LINODE->value => [
                'name'   => 'Akamai (Linode) Object Storage',
                'url'    => 'https://www.linode.com/products/object-storage/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_LINODE_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_LINODE_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_LINODE_REGION', 'us-east-1'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_LINODE_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_LINODE_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_LINODE_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_LINODE_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_LINODE_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_LINODE_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::SCALEWAY->value => [
                'name'   => 'Scaleway Object Storage',
                'url'    => 'https://www.scaleway.com/en/object-storage/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_SCALEWAY_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_SCALEWAY_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_SCALEWAY_REGION', 'fr-par'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_SCALEWAY_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_SCALEWAY_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_SCALEWAY_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_SCALEWAY_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_SCALEWAY_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_SCALEWAY_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::VULTR->value => [
                'name'   => 'Vultr Object Storage',
                'url'    => 'https://www.vultr.com/products/object-storage/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_VULTR_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_VULTR_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_VULTR_REGION', 'ewr1'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_VULTR_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_VULTR_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_VULTR_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_VULTR_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_VULTR_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_VULTR_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::OVHCLOUD->value => [
                'name'   => 'OVHcloud Object Storage',
                'url'    => 'https://www.ovhcloud.com/en/public-cloud/object-storage/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_OVH_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_OVH_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_OVH_REGION', 'gra'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_OVH_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_OVH_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_OVH_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_OVH_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_OVH_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_OVH_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::S3_COMPATIBLE->value => [
                'name'   => 'S3-compatible',
                'url'    => 'https://docs.aws.amazon.com/AmazonS3/latest/API/',
                'config' => [
                    'key'                     => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_KEY'),
                    'secret'                  => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_SECRET'),
                    'region'                  => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_REGION'),
                    'bucket'                  => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_BUCKET'),
                    'endpoint'                => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_ENDPOINT'),
                    'url'                     => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_URL'),
                    'root'                    => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_ROOT'),
                    'use_path_style_endpoint' => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_PATH_STYLE'),
                    'visibility'              => env('LARANAIL_MULTISTORAGE_S3_COMPATIBLE_VISIBILITY'),
                ],
            ],
            MultiStorageDiskEnum::GOOGLE_CLOUD_STORAGE->value => [
                'name'   => 'Google Cloud Storage',
                'url'    => 'https://cloud.google.com/storage',
                'config' => [
                    'project_id' => env('LARANAIL_MULTISTORAGE_GCS_PROJECT_ID'),
                    'key_file'   => env('LARANAIL_MULTISTORAGE_GCS_KEY_FILE'),
                    'bucket'     => env('LARANAIL_MULTISTORAGE_GCS_BUCKET'),
                    'root'       => env('LARANAIL_MULTISTORAGE_GCS_ROOT'),
                    'url'        => env('LARANAIL_MULTISTORAGE_GCS_URL'),
                ],
            ],
            MultiStorageDiskEnum::AZURE_BLOB->value => [
                'name'   => 'Azure Blob Storage',
                'url'    => 'https://azure.microsoft.com/products/storage/blobs',
                'config' => [
                    'connection_string' => env('LARANAIL_MULTISTORAGE_AZURE_CONNECTION_STRING'),
                    'container'         => env('LARANAIL_MULTISTORAGE_AZURE_CONTAINER'),
                    'root'              => env('LARANAIL_MULTISTORAGE_AZURE_ROOT'),
                ],
            ],
            MultiStorageDiskEnum::GOOGLE_DRIVE->value => [
                'name'   => 'Google Drive',
                'url'    => 'https://www.google.com/drive/',
                'config' => [
                    'client_id'        => env('LARANAIL_MULTISTORAGE_GOOGLE_DRIVE_CLIENT_ID'),
                    'client_secret'    => env('LARANAIL_MULTISTORAGE_GOOGLE_DRIVE_CLIENT_SECRET'),
                    'refresh_token'    => env('LARANAIL_MULTISTORAGE_GOOGLE_DRIVE_REFRESH_TOKEN'),
                    'folder'           => env('LARANAIL_MULTISTORAGE_GOOGLE_DRIVE_FOLDER', '/'),
                    'shared_folder_id' => env('LARANAIL_MULTISTORAGE_GOOGLE_DRIVE_SHARED_FOLDER_ID'),
                    'team_drive_id'    => env('LARANAIL_MULTISTORAGE_GOOGLE_DRIVE_TEAM_DRIVE_ID'),
                ],
            ],
            MultiStorageDiskEnum::BOX->value => [
                'name'   => 'Box',
                'url'    => 'https://www.box.com/',
                'config' => [
                    'client_id'     => env('LARANAIL_MULTISTORAGE_BOX_CLIENT_ID'),
                    'client_secret' => env('LARANAIL_MULTISTORAGE_BOX_CLIENT_SECRET'),
                    'subject_type'  => env('LARANAIL_MULTISTORAGE_BOX_SUBJECT_TYPE', 'enterprise'),
                    'subject_id'    => env('LARANAIL_MULTISTORAGE_BOX_SUBJECT_ID'),
                    'access_token'  => env('LARANAIL_MULTISTORAGE_BOX_ACCESS_TOKEN'),
                    'folder_id'     => env('LARANAIL_MULTISTORAGE_BOX_FOLDER_ID', '0'),
                ],
            ],
            MultiStorageDiskEnum::MICROSOFT_ONEDRIVE->value => [
                'name'   => 'Microsoft OneDrive',
                'url'    => 'https://www.microsoft.com/microsoft-365/onedrive',
                'config' => [
                    'tenant_id'      => env('LARANAIL_MULTISTORAGE_ONEDRIVE_TENANT_ID'),
                    'client_id'      => env('LARANAIL_MULTISTORAGE_ONEDRIVE_CLIENT_ID'),
                    'client_secret'  => env('LARANAIL_MULTISTORAGE_ONEDRIVE_CLIENT_SECRET'),
                    'access_token'   => env('LARANAIL_MULTISTORAGE_ONEDRIVE_ACCESS_TOKEN'),
                    'drive'          => env('LARANAIL_MULTISTORAGE_ONEDRIVE_DRIVE'),
                    'directory_type' => env('LARANAIL_MULTISTORAGE_ONEDRIVE_DIRECTORY_TYPE', 'drives'),
                ],
            ],
            MultiStorageDiskEnum::DROPBOX->value => [
                'name'   => 'Dropbox',
                'url'    => 'https://www.dropbox.com/',
                'config' => [
                    'app_key'       => env('LARANAIL_MULTISTORAGE_DROPBOX_APP_KEY'),
                    'app_secret'    => env('LARANAIL_MULTISTORAGE_DROPBOX_APP_SECRET'),
                    'refresh_token' => env('LARANAIL_MULTISTORAGE_DROPBOX_REFRESH_TOKEN'),
                    'access_token'  => env('LARANAIL_MULTISTORAGE_DROPBOX_ACCESS_TOKEN'),
                    'root'          => env('LARANAIL_MULTISTORAGE_DROPBOX_ROOT'),
                ],
            ],
            MultiStorageDiskEnum::BUNNY->value => [
                'name'   => 'Bunny Storage',
                'url'    => 'https://bunny.net/storage/',
                'config' => [
                    'storage_zone'  => env('LARANAIL_MULTISTORAGE_BUNNY_STORAGE_ZONE'),
                    'api_key'       => env('LARANAIL_MULTISTORAGE_BUNNY_API_KEY'),
                    'region'        => env('LARANAIL_MULTISTORAGE_BUNNY_REGION', 'de'),
                    'pull_zone_url' => env('LARANAIL_MULTISTORAGE_BUNNY_PULL_ZONE_URL'),
                    'root'          => env('LARANAIL_MULTISTORAGE_BUNNY_ROOT'),
                ],
            ],
            MultiStorageDiskEnum::FTP->value => [
                'name'   => 'FTP',
                'url'    => 'https://laravel.com/docs/filesystem#ftp-driver-configuration',
                'config' => [
                    'host'     => env('LARANAIL_MULTISTORAGE_FTP_HOST'),
                    'username' => env('LARANAIL_MULTISTORAGE_FTP_USERNAME'),
                    'password' => env('LARANAIL_MULTISTORAGE_FTP_PASSWORD'),
                    'port'     => env('LARANAIL_MULTISTORAGE_FTP_PORT', 21),
                    'root'     => env('LARANAIL_MULTISTORAGE_FTP_ROOT'),
                    'passive'  => env('LARANAIL_MULTISTORAGE_FTP_PASSIVE', true),
                    'ssl'      => env('LARANAIL_MULTISTORAGE_FTP_SSL', false),
                    'timeout'  => env('LARANAIL_MULTISTORAGE_FTP_TIMEOUT', 30),
                ],
            ],
            MultiStorageDiskEnum::SFTP->value => [
                'name'   => 'SFTP',
                'url'    => 'https://laravel.com/docs/filesystem#sftp-driver-configuration',
                'config' => [
                    'host'             => env('LARANAIL_MULTISTORAGE_SFTP_HOST'),
                    'username'         => env('LARANAIL_MULTISTORAGE_SFTP_USERNAME'),
                    'password'         => env('LARANAIL_MULTISTORAGE_SFTP_PASSWORD'),
                    'private_key'      => env('LARANAIL_MULTISTORAGE_SFTP_PRIVATE_KEY'),
                    'passphrase'       => env('LARANAIL_MULTISTORAGE_SFTP_PASSPHRASE'),
                    'host_fingerprint' => env('LARANAIL_MULTISTORAGE_SFTP_HOST_FINGERPRINT'),
                    'port'             => env('LARANAIL_MULTISTORAGE_SFTP_PORT', 22),
                    'root'             => env('LARANAIL_MULTISTORAGE_SFTP_ROOT'),
                    'timeout'          => env('LARANAIL_MULTISTORAGE_SFTP_TIMEOUT', 30),
                ],
            ],
        ],
    ],

    // Read by ServiceConfigTrait::isUsePathStyleEndpoint(). Each disk's own use_path_style_endpoint wins.
    'use_path_style_endpoint' => env('DO_USE_PATH_STYLE_ENDPOINT', false),
];
