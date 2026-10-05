<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Services\Disks;

use Google\Cloud\Storage\StorageClient;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;
use Simtabi\Laranail\MultiStorage\Services\MultiStorageServiceTemplate;

/**
 * Google Cloud Storage (league/flysystem-google-cloud-storage). Settings: bucket, project_id, and
 * key_file (a path to a service-account JSON file, or its decoded contents); without key_file the
 * client uses Application Default Credentials. root is a path prefix; url a public base URL.
 */
final class GoogleCloudStorageService extends MultiStorageServiceTemplate
{
    public function __construct(array $config, ?MultiStorageDiskEnum $diskName = null)
    {
        parent::__construct($config, $diskName);
    }

    protected function buildFilesystem(): Filesystem
    {
        $this->requireClass(GoogleCloudStorageAdapter::class, 'league/flysystem-google-cloud-storage');
        $this->requireSettings(['bucket']);

        $keyFile = $this->setting('key_file');

        $client = new StorageClient(array_filter([
            'projectId'   => $this->setting('project_id'),
            'keyFilePath' => is_string($keyFile) ? $keyFile : null,
            'keyFile'     => is_array($keyFile) ? $keyFile : null,
        ]));

        return $this->wrap(
            new GoogleCloudStorageAdapter($client->bucket((string) $this->setting('bucket')), (string) $this->setting('root', '')),
            array_filter(['url' => $this->setting('url')]),
        );
    }
}
