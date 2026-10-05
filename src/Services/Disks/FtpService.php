<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use League\Flysystem\Ftp\FtpAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * FTP, through Laravel's ftp driver (league/flysystem-ftp). Settings: host, username, password,
 * port (21), root, passive (true), ssl (false), timeout (30).
 */
final class FtpService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    public function diskConfig(): array
    {
        $this->requireSettings(['host']);

        return array_filter([
            'driver'   => 'ftp',
            'host'     => $this->setting('host'),
            'username' => $this->setting('username'),
            'password' => $this->setting('password'),
            'port'     => (int) $this->setting('port', 21),
            'root'     => $this->setting('root'),
            'passive'  => filter_var($this->setting('passive', true), FILTER_VALIDATE_BOOL),
            'ssl'      => filter_var($this->setting('ssl', false), FILTER_VALIDATE_BOOL),
            'timeout'  => (int) $this->setting('timeout', 30),
            'url'      => $this->setting('url'),
            'throw'    => true,
        ], static fn (mixed $value): bool => $value !== null);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(FtpAdapter::class, 'league/flysystem-ftp');

        return Storage::build($this->diskConfig());
    }
}
