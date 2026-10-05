<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Illuminate\Contracts\Filesystem\Filesystem;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNClient;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNAdapter;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Bunny Storage (platformcommunity/flysystem-bunnycdn). Settings: storage_zone, api_key (the storage
 * zone's password, not the account API key), region (de, uk, se, ny, la, sg, syd, br, jh; default de),
 * pull_zone_url (for url()), root.
 */
final class BunnyService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(BunnyCDNAdapter::class, 'platformcommunity/flysystem-bunnycdn');
        $this->requireSettings(['storage_zone', 'api_key']);

        $adapter = new BunnyCDNAdapter(
            new BunnyCDNClient((string) $this->setting('storage_zone'), (string) $this->setting('api_key'), (string) $this->setting('region', 'de')),
            (string) $this->setting('pull_zone_url', ''),
            (string) $this->setting('root', ''),
        );

        return $this->wrap($adapter, array_filter(['url' => $this->setting('pull_zone_url')]));
    }
}
