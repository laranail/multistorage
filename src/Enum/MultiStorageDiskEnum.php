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

    public function test()
    {

    }
}
