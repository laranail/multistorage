<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Aws\Result;
use Aws\MockHandler;
use Aws\CommandInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Helpers\FileSecurityUtility;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Services\Disks\MicrosoftOneDriveService;

final class HardeningTest extends TestCase
{
    #[TestWith(['../6/other.txt'])]
    #[TestWith(['a/../../6/other.txt'])]
    #[TestWith(['a\\..\\..\\6\\other.txt'])]
    public function test_a_path_cannot_leave_the_folder(string $path): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('users/6/other.txt', 'theirs');
        $service = MultiStorage::serviceFor(MultiStorageDiskEnum::LOCAL_DISK, ['config' => ['disk' => 'local']])->setFolder('users/5');

        $this->expectException(MultiStorageException::class);

        $service->retrieve($path);
    }

    public function test_a_folder_cannot_climb_either_and_dots_in_names_still_work(): void
    {
        Storage::fake('local');
        $service = MultiStorage::serviceFor(MultiStorageDiskEnum::LOCAL_DISK, ['config' => ['disk' => 'local']]);

        $this->assertSame('users/5/a..b.txt', $service->setFolder('users/5')->path('a..b.txt'));

        $this->expectException(MultiStorageException::class);
        $service->setFolder('users/5/../6');
    }

    #[TestWith(['.htaccess', 'htaccess'])]
    #[TestWith(['a/.env', 'a/env'])]
    #[TestWith(['a/..hidden', 'a/hidden'])]
    #[TestWith(['photo.v2.jpg', 'photo.v2.jpg'])]
    public function test_sanitizing_leaves_no_hidden_file(string $in, string $out): void
    {
        $this->assertSame($out, FileSecurityUtility::sanitizeFilePath($in));
    }

    public function test_onedrive_rebuilds_when_its_token_is_renewed(): void
    {
        Http::fake(['login.microsoftonline.com/*' => Http::sequence()
            ->push(['access_token' => TestCredentials::secret('first'), 'expires_in' => 3600])
            ->push(['access_token' => TestCredentials::secret('second'), 'expires_in' => 3600])]);

        $service = new class(['config' => ['drive' => 'd', 'tenant_id' => 't', 'client_id' => 'c', 'client_secret' => TestCredentials::secret('onedrive')]], MultiStorageDiskEnum::MICROSOFT_ONEDRIVE) extends MicrosoftOneDriveService
        {
            public int $builds = 0;

            protected function buildFilesystem(): Filesystem
            {
                $this->issueToken();
                $this->builds++;

                return Storage::fake('local');
            }
        };

        $service->filesystem();
        $service->filesystem();
        $this->assertSame(1, $service->builds);

        $this->travel(2)->hours();
        $service->filesystem();
        $this->assertSame(2, $service->builds);
    }

    public function test_digitalocean_is_private_unless_configured_public(): void
    {
        $config = require __DIR__ . '/../../config/multistorage.php';

        $this->assertNull($config['services']['all']['digitalocean_spaces']['config']['visibility']);
    }

    public function test_a_private_profile_stays_private_on_a_public_disk(): void
    {
        $s3 = new MockHandler;
        $acl = null;
        $s3->append(static function (CommandInterface $command) use (&$acl): Result {
            $acl = $command['ACL'];

            return new Result;
        });
        config()->set('laranail.multistorage.services.all.amazon_s3.config', [
            'key'        => 'AKIDEXAMPLE', 'secret' => TestCredentials::secret('storage'), 'bucket' => 'acme',
            'visibility' => 'public', 'options' => ['handler' => $s3],
        ]);

        $this->app->make(Uploader::class)
            ->using(UploadProfile::make()->disk(MultiStorageDiskEnum::AMAZON_S3))
            ->store(UploadedFile::fake()->createWithContent('a.txt', 'hello'));

        $this->assertSame('private', $acl);
    }
}
