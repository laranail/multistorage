<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Masbug\Flysystem\GoogleDriveAdapter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Google Drive (masbug/flysystem-google-drive-ext). Settings: client_id, client_secret, refresh_token
 * (the Google client refreshes access tokens itself), folder (a folder id or path; default the drive
 * root), shared_folder_id, team_drive_id.
 */
class GoogleDriveService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(GoogleDriveAdapter::class, 'masbug/flysystem-google-drive-ext');
        $this->requireSettings(['client_id', 'client_secret', 'refresh_token']);

        $client = new \Google\Client;
        $client->setClientId((string) $this->setting('client_id'));
        $client->setClientSecret((string) $this->setting('client_secret'));
        $client->refreshToken((string) $this->setting('refresh_token'));

        $options = array_filter([
            'sharedFolderId' => $this->setting('shared_folder_id'),
            'teamDriveId'    => $this->setting('team_drive_id'),
        ]);

        return $this->wrap(new GoogleDriveAdapter(new \Google\Service\Drive($client), (string) $this->setting('folder', '/'), $options));
    }
}
