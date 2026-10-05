<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Spatie\Dropbox\Client;
use Spatie\FlysystemDropbox\DropboxAdapter;
use Spatie\Dropbox\RefreshableTokenProvider;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Support\Auth\OAuthTokenFetcher;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;
use Simtabi\Laranail\MultiStorage\Support\Dropbox\DropboxTokenProvider;

/**
 * Dropbox (spatie/flysystem-dropbox). Configure app_key, app_secret and refresh_token: access tokens
 * expire after four hours and are refreshed from those. A fixed access_token is accepted for scripts
 * and tests. root is a path prefix inside the app folder.
 */
class DropboxService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(DropboxAdapter::class, 'spatie/flysystem-dropbox');

        if ($this->setting('access_token') !== null) {
            $client = new Client((string) $this->setting('access_token'));
        } else {
            $this->requireSettings(['app_key', 'app_secret', 'refresh_token']);
            // Refreshable token providers arrived in spatie/dropbox-api 1.20.
            $this->requireClass(RefreshableTokenProvider::class, 'spatie/dropbox-api:^1.20');

            $client = new Client(new DropboxTokenProvider(
                app(OAuthTokenFetcher::class),
                (string) $this->setting('app_key'),
                (string) $this->setting('app_secret'),
                (string) $this->setting('refresh_token'),
            ));
        }

        return $this->wrap(new DropboxAdapter($client, (string) $this->setting('root', '')));
    }
}
