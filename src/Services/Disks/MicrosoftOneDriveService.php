<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Microsoft\Graph\Graph;
use Justus\FlysystemOneDrive\OneDriveAdapter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Support\Auth\OAuthTokenFetcher;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Microsoft OneDrive and SharePoint document libraries, through Microsoft Graph
 * (justus/flysystem-onedrive). Configure tenant_id, client_id and client_secret of an app registration
 * with Files.ReadWrite.All application permission; access tokens are fetched and cached from those.
 * A fixed access_token is accepted for scripts and tests.
 *
 * drive is the drive id (directory_type `drives`, the default) or, with directory_type `users`,
 * `<user id or principal name>/drive`.
 */
class MicrosoftOneDriveService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(OneDriveAdapter::class, 'justus/flysystem-onedrive');
        $this->requireSettings(['drive']);

        $graph = new Graph;
        $graph->setAccessToken($this->accessToken());

        return $this->wrap(new OneDriveAdapter($graph, (string) $this->setting('drive'), [
            'directory_type' => (string) $this->setting('directory_type', 'drives'),
        ]));
    }

    protected function accessToken(): string
    {
        if ($this->setting('access_token') !== null) {
            return (string) $this->setting('access_token');
        }

        $this->requireSettings(['tenant_id', 'client_id', 'client_secret']);

        return app(OAuthTokenFetcher::class)->fetch(
            $this->diskName,
            "https://login.microsoftonline.com/{$this->setting('tenant_id')}/oauth2/v2.0/token",
            [
                'grant_type'    => 'client_credentials',
                'client_id'     => (string) $this->setting('client_id'),
                'client_secret' => (string) $this->setting('client_secret'),
                'scope'         => 'https://graph.microsoft.com/.default',
            ],
        );
    }
}
