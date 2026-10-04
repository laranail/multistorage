<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Azure Blob Storage (azure-oss/storage-blob-flysystem). Settings: connection_string, container,
 * root (a path prefix). Azure has no per-blob visibility, so visibility changes are ignored rather
 * than thrown.
 */
final class AzureBlobService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(AzureBlobStorageAdapter::class, 'azure-oss/storage-blob-flysystem');
        $this->requireSettings(['connection_string', 'container']);

        $container = BlobServiceClient::fromConnectionString((string) $this->setting('connection_string'))
            ->getContainerClient((string) $this->setting('container'));

        return $this->wrap(new AzureBlobStorageAdapter(
            $container,
            (string) $this->setting('root', ''),
            visibilityHandling: AzureBlobStorageAdapter::ON_VISIBILITY_IGNORE,
        ));
    }
}
