<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\Disks\WasabiService;
use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Services\Disks\LocalStorageService;

/**
 * Every disk the enum names resolves to a service and builds a filesystem.
 *
 * Until 2026-10, twelve of the fourteen disks were empty stubs, one had no factory arm, and the two
 * that were implemented failed to load. The disk list here is MultiStorageDiskEnum::cases(), not a
 * hand-kept array, so a case added without a working service fails this test.
 */
final class DiskRegistryTest extends TestCase
{
    /** The optional adapter package each disk needs, for disks that need one. */
    private const array OPTIONAL = [
        'google_cloud_storage' => 'League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter',
        'google_drive'         => 'Masbug\Flysystem\GoogleDriveAdapter',
        'onedrive'             => 'Justus\FlysystemOneDrive\OneDriveAdapter',
        'azure_blob'           => 'AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter',
        'dropbox'              => 'Spatie\FlysystemDropbox\DropboxAdapter',
        'bunny'                => 'PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNAdapter',
        'ftp'                  => 'League\Flysystem\Ftp\FtpAdapter',
        'sftp'                 => 'League\Flysystem\PhpseclibV3\SftpAdapter',
    ];

    /** @return iterable<string, array{MultiStorageDiskEnum}> */
    public static function disks(): iterable
    {
        foreach (MultiStorageDiskEnum::cases() as $case) {
            yield $case->value => [$case];
        }
    }

    public function test_the_disk_list_is_not_empty(): void
    {
        // Every other test here iterates the enum; an empty enum would pass them all.
        $this->assertGreaterThanOrEqual(25, count(MultiStorageDiskEnum::cases()));
    }

    public function test_every_disk_has_a_fixture(): void
    {
        $this->assertSame(
            [],
            array_values(array_diff(array_map(static fn ($c) => $c->value, MultiStorageDiskEnum::cases()), array_keys(self::fixtures()))),
        );
    }

    #[DataProvider('disks')]
    public function test_every_disk_resolves_to_a_service(MultiStorageDiskEnum $disk): void
    {
        $service = MultiStorage::serviceFor($disk, ['config' => self::fixtures()[$disk->value]]);

        $this->assertInstanceOf(MultiStorage::serviceClass($disk), $service);
        $this->assertInstanceOf(MultiStorageInterface::class, $service);
        $this->assertNotSame('', $disk->label());
    }

    #[DataProvider('disks')]
    public function test_every_disk_builds_a_filesystem_or_names_the_package_it_needs(MultiStorageDiskEnum $disk): void
    {
        $service = MultiStorage::serviceFor($disk, ['config' => self::fixtures()[$disk->value]]);
        $adapter = self::OPTIONAL[$disk->value] ?? null;

        if ($adapter !== null && ! class_exists($adapter)) {
            $this->expectException(MultiStorageException::class);
            $this->expectExceptionMessage('composer require');
        }

        if ($disk === MultiStorageDiskEnum::GOOGLE_DRIVE && class_exists((string) $adapter)) {
            $this->markTestSkipped('Building the Google Drive client exchanges the refresh token over the network.');
        }

        $this->assertInstanceOf(Filesystem::class, $service->filesystem());
    }

    #[DataProvider('disks')]
    public function test_an_unconfigured_disk_says_which_settings_are_missing(MultiStorageDiskEnum $disk): void
    {
        if ($disk === MultiStorageDiskEnum::LOCAL_DISK) {
            $this->assertInstanceOf(Filesystem::class, MultiStorage::serviceFor($disk, [])->filesystem());

            return;
        }

        $adapter = self::OPTIONAL[$disk->value] ?? null;

        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessageMatches(
            $adapter !== null && ! class_exists($adapter) ? '/composer require/' : '/is not configured: set laranail\.multistorage\.services\.all\.' . preg_quote($disk->value, '/') . '\.config\./',
        );

        MultiStorage::serviceFor($disk, [])->filesystem();
    }

    public function test_every_disk_is_documented_and_configured(): void
    {
        $page = (string) file_get_contents(__DIR__ . '/../../docs/tools/disks.md');
        $config = require __DIR__ . '/../../config/multistorage.php';

        foreach (MultiStorageDiskEnum::cases() as $disk) {
            $this->assertStringContainsString("| `{$disk->name}` | `{$disk->value}` |", $page, "{$disk->value} is missing from docs/tools/disks.md");
            $this->assertArrayHasKey($disk->value, $config['services']['all'], "{$disk->value} is missing from config/multistorage.php");
            $this->assertSame($disk->label(), $config['services']['all'][$disk->value]['name']);
        }
    }

    public function test_no_disk_means_the_configured_default(): void
    {
        $this->assertInstanceOf(LocalStorageService::class, (new MultiStorage)->getService());

        Config::set('laranail.multistorage.services.default', 'wasabi');

        $this->assertInstanceOf(WasabiService::class, (new MultiStorage)->getService());
    }

    public function test_an_unknown_default_is_reported(): void
    {
        Config::set('laranail.multistorage.services.default', 'floppy');

        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessage('Unsupported disk: floppy');

        new MultiStorage;
    }

    public function test_the_container_resolves_the_default_service(): void
    {
        $this->assertInstanceOf(LocalStorageService::class, $this->app->make(MultiStorageInterface::class));
        $this->assertInstanceOf(LocalStorageService::class, $this->app->make(MultiStorage::class)->getService());
    }

    public function test_disk_switches_by_name(): void
    {
        $this->assertInstanceOf(WasabiService::class, (new MultiStorage)->disk('wasabi'));

        $this->expectException(MultiStorageException::class);
        (new MultiStorage)->disk('floppy');
    }

    /**
     * A minimal working config per disk. A disk added to the enum without an entry here fails
     * test_every_disk_has_a_fixture.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function fixtures(): array
    {
        $s3 = ['key' => 'AKIDEXAMPLE', 'secret' => TestCredentials::secret('storage'), 'bucket' => 'acme'];

        return [
            'local'                => [],
            'amazon_s3'            => $s3,
            'cloudflare_r2'        => $s3 + ['account_id' => 'abc123'],
            'contabo'              => $s3,
            'backblaze_b2'         => $s3,
            'idrive_e2'            => $s3 + ['endpoint' => 'https://x1y2.va.idrivee2-11.com'],
            'storj'                => $s3,
            'wasabi'               => $s3,
            'digitalocean_spaces'  => $s3,
            'minio'                => $s3 + ['endpoint' => 'http://127.0.0.1:9000'],
            'hetzner'              => $s3,
            'linode'               => $s3,
            'scaleway'             => $s3,
            'vultr'                => $s3,
            'ovhcloud'             => $s3,
            's3_compatible'        => $s3 + ['endpoint' => 'https://objects.example.test'],
            'google_cloud_storage' => ['bucket' => 'acme', 'project_id' => 'acme', 'key_file' => self::serviceAccount()],
            'azure_blob'           => ['connection_string' => 'DefaultEndpointsProtocol=https;AccountName=acme;AccountKey=c2VjcmV0;EndpointSuffix=core.windows.net', 'container' => 'files'],
            'google_drive'         => ['client_id' => 'id', 'client_secret' => TestCredentials::secret('drive'), 'refresh_token' => TestCredentials::secret('refresh')],
            'box'                  => ['access_token' => TestCredentials::secret('developer')],
            'onedrive'             => ['access_token' => TestCredentials::secret('onedrive'), 'drive' => 'b!drive-id'],
            'dropbox'              => ['access_token' => TestCredentials::secret('dropbox')],
            'bunny'                => ['storage_zone' => 'acme', 'api_key' => TestCredentials::secret('bunny')],
            'ftp'                  => ['host' => 'ftp.example.test', 'username' => 'u', 'password' => 'p'],
            'sftp'                 => ['host' => 'sftp.example.test', 'username' => 'u', 'password' => 'p'],
        ];
    }

    /** A syntactically valid, unusable service-account key, so the GCS client builds offline. */
    private static function serviceAccount(): array
    {
        return [
            'type'         => 'service_account',
            'project_id'   => 'acme',
            'private_key'  => "-----BEGIN PRIVATE KEY-----\nMIIB\n-----END PRIVATE KEY-----\n",
            'client_email' => 'svc@acme.iam.gserviceaccount.com',
        ];
    }
}
