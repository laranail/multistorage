<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Illuminate\Http\Client\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Support\Box\BoxAdapter;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Support\Auth\OAuthTokenFetcher;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Box, through the package's own BoxAdapter (no extra dependency). Configure client_id and
 * client_secret of a Box app using Client Credentials Grant, with subject_type `enterprise` (and the
 * enterprise id as subject_id) or `user` (and a user id); tokens are fetched and cached from those.
 * A fixed developer access_token is accepted for scripts and tests. folder_id is the root folder
 * (default `0`, the account root).
 */
class BoxService extends MultiStorageServiceTemplate
{
    public const string TOKEN_URL = 'https://api.box.com/oauth2/token';

    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        if ($this->setting('access_token') === null) {
            $this->requireSettings(['client_id', 'client_secret', 'subject_id']);
        }

        return $this->wrap(new BoxAdapter(
            app(Factory::class),
            fn (): string => $this->accessToken(),
            (string) $this->setting('folder_id', '0'),
        ));
    }

    protected function accessToken(): string
    {
        if ($this->setting('access_token') !== null) {
            return (string) $this->setting('access_token');
        }

        return app(OAuthTokenFetcher::class)->fetch($this->diskName, self::TOKEN_URL, [
            'grant_type'       => 'client_credentials',
            'client_id'        => (string) $this->setting('client_id'),
            'client_secret'    => (string) $this->setting('client_secret'),
            'box_subject_type' => (string) $this->setting('subject_type', 'enterprise'),
            'box_subject_id'   => (string) $this->setting('subject_id'),
        ]);
    }
}
