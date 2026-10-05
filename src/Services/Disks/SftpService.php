<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * SFTP, through Laravel's sftp driver (league/flysystem-sftp-v3). Settings: host, username, and either
 * password or private_key (a path or the key itself) with an optional passphrase; port (22), root,
 * timeout (30), host_fingerprint.
 */
final class SftpService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    public function diskConfig(): array
    {
        $this->requireSettings(['host', 'username']);

        return array_filter([
            'driver'          => 'sftp',
            'host'            => $this->setting('host'),
            'username'        => $this->setting('username'),
            'password'        => $this->setting('password'),
            'privateKey'      => $this->setting('private_key'),
            'passphrase'      => $this->setting('passphrase'),
            'hostFingerprint' => $this->setting('host_fingerprint'),
            'port'            => (int) $this->setting('port', 22),
            'root'            => $this->setting('root'),
            'timeout'         => (int) $this->setting('timeout', 30),
            'url'             => $this->setting('url'),
            'throw'           => true,
        ], static fn (mixed $value): bool => $value !== null);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(SftpAdapter::class, 'league/flysystem-sftp-v3');

        return Storage::build($this->diskConfig());
    }
}
