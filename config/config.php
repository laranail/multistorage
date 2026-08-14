<?php

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

return [
    'tinify_key' => env('TINIFY_API_KEY', ''),

    'root_folder_name' => env('KABATI_FOLDER', 'kabati'),

    'services' => [
        'default' => MultiStorageDiskEnum::LOCAL_DISK->value,
        'all'     => [
            MultiStorageDiskEnum::LOCAL_DISK->value           => [
                'name'   => 'Cloudflare R2',
                'url'    => 'https://www.cloudflare.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::CLOUDFLARE_R2->value        => [
                'name'   => 'Cloudflare R2',
                'url'    => 'https://www.cloudflare.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::CONTABO->value              => [
                'name'   => 'Contabo',
                'url'    => 'https://contabo.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::BACKBLAZE_B2->value         => [
                'name'   => 'Backblaze B2',
                'url'    => 'https://www.backblaze.com/b2/cloud-storage.html',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::IDRIVE_E2->value            => [
                'name'   => 'iDrive E2',
                'url'    => 'https://www.idrive.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::STORJ->value                => [
                'name'   => 'Storj',
                'url'    => 'https://storj.io/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::WASABI->value               => [
                'name'   => 'Wasabi',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::AMAZON_S3->value            => [
                'name'   => 'Amazon S3',
                'url'    => 'https://aws.amazon.com/s3/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::GOOGLE_DRIVE->value         => [
                'name'   => 'Google Drive',
                'url'    => 'https://drive.google.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::BOX->value                  => [
                'name'   => 'Box',
                'url'    => 'https://www.box.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::MICROSOFT_ONEDRIVE->value   => [
                'name'   => 'Microsoft OneDrive',
                'url'    => 'https://onedrive.live.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::BUNNY->value              => [
                'name'   => 'Bunny Storage',
                'url'    => 'https://www.bunny.net/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::DROPBOX->value              => [
                'name'   => 'Dropbox',
                'url'    => 'https://www.dropbox.com/',
                'config' => [

                ],
            ],
            MultiStorageDiskEnum::DIGITALOCEAN_SPACES->value  => [
                'name'   => 'Digital Ocean Spaces',
                'url'    => 'https://www.digitalocean.com/',
                'config' => [
                    'key'                     => env('DO_ACCESS_KEY_ID'),
                    'secret'                  => env('DO_SECRET_ACCESS_KEY'),
                    'region'                  => env('DO_DEFAULT_REGION'),
                    'bucket'                  => env('DO_BUCKET'),
                    'cdn_endpoint'            => env('DO_CDN_ENDPOINT'),
                    'url'                     => env('DO_URL'),
                    'endpoint'                => env('DO_ENDPOINT'),
                    'use_path_style_endpoint' => env('DO_USE_PATH_STYLE_ENDPOINT', false),
                    'visibility'              => env('DO_VISIBILITY', 'public'),
                ],
            ],
        ],

    ],

    'use_path_style_endpoint' => env('DO_USE_PATH_STYLE_ENDPOINT', false),
];
