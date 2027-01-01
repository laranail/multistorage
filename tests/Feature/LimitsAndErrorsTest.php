<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Mockery;
use RuntimeException;
use ReflectionProperty;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use PHPUnit\Framework\Attributes\TestWith;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;
use Simtabi\Laranail\MultiStorage\Uploads\FileSlots;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Uploads\ClamAvScanner;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Exceptions\FileOperationFailed;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

final class LimitsAndErrorsTest extends TestCase
{
    public function test_a_grant_accepts_no_more_than_its_files(): void
    {
        Storage::fake('local');
        $uploader = $this->app->make(Uploader::class)->using(UploadProfile::make()->maxFiles(2))->under('grant-one');
        $file = static fn (): UploadedFile => UploadedFile::fake()->createWithContent('a.txt', 'hello');

        $uploader->store($file());
        $uploader->store($file());

        try {
            $uploader->store($file());
            $this->fail('A third file was accepted.');
        } catch (UploadRejected $e) {
            $this->assertSame('files', $e->reason);
        }

        $this->assertCount(2, Storage::disk('local')->allFiles('uploads'));
    }

    public function test_taking_a_slot_again_costs_nothing_and_releasing_frees_it(): void
    {
        $slots = $this->app->make(FileSlots::class);

        $slots->take('g', 1, 'a', 60);
        $slots->take('g', 1, 'a', 60);
        $this->assertFalse($slots->available('g', 1));

        $slots->release('g', 1, 'a');
        $this->assertTrue($slots->available('g', 1));
    }

    #[TestWith(['delete'])]
    #[TestWith(['retrieve'])]
    #[TestWith(['exists'])]
    #[TestWith(['fetchFileInfo'])]
    #[TestWith(['url'])]
    #[TestWith(['copy'])]
    #[TestWith(['move'])]
    public function test_every_operation_raises_the_package_exception(string $operation): void
    {
        $adapter = Storage::fake('local');
        $broken = new class
        {
            public function __call(string $method, array $arguments): never
            {
                throw new RuntimeException('disk on fire');
            }
        };
        $service = MultiStorage::serviceFor(MultiStorageDiskEnum::LOCAL_DISK, ['config' => ['disk' => 'local']]);
        (new ReflectionProperty($service, 'filesystem'))->setValue($service, Mockery::mock($adapter, static function ($mock): void {
            foreach (['delete', 'exists', 'url', 'copy', 'move'] as $method) {
                $mock->shouldReceive($method)->andThrow(new RuntimeException('disk on fire'));
            }
        }));

        try {
            in_array($operation, ['copy', 'move'], true) ? $service->{$operation}('a', 'b') : $service->{$operation}('a');
            $this->fail('Nothing was thrown.');
        } catch (FileOperationFailed $e) {
            $this->assertInstanceOf(MultiStorageException::class, $e);
            $this->assertInstanceOf(FilesystemException::class, $e);
            $this->assertSame('disk on fire', $e->getPrevious()?->getMessage());
        }
    }

    #[TestWith(['stream: OK', null])]
    #[TestWith(['stream: Eicar-Test-Signature FOUND', 'malware'])]
    #[TestWith(['INSTREAM size limit exceeded. ERROR', 'unscanned'])]
    #[TestWith(['', 'unscanned'])]
    public function test_clamav_passes_only_a_clean_answer(string $reply, ?string $outcome): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $address = 'tcp://' . stream_socket_get_name($server, false);
        $body = str_repeat('x', 70_000);

        // The other end runs in a child, because the scanner blocks until it is answered.
        $child = proc_open([PHP_BINARY, '-r', '
            $s = fopen("php://fd/3", "r+"); $c = stream_socket_accept($s, 10);
            $head = stream_get_contents($c, 10); $total = 0;
            while (($n = unpack("N", stream_get_contents($c, 4))[1]) > 0) { $total += strlen(stream_get_contents($c, $n)); }
            file_put_contents("php://stderr", $head . "|" . $total);
            if ($argv[1] !== "") { fwrite($c, $argv[1] . "\0"); }
            fclose($c);
        ', '--', $reply], [2 => ['pipe', 'w'], 3 => $server], $pipes);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $body);
        rewind($stream);

        try {
            (new ClamAvScanner($address, 10))->scan($stream);
            $result = null;
        } catch (UploadRejected $e) {
            $result = $e->reason;
        } catch (MultiStorageException) {
            $result = 'unscanned';
        }

        $this->assertSame("zINSTREAM\0|70000", stream_get_contents($pipes[2]));
        $this->assertSame($outcome, $result);
        proc_close($child);
    }

    public function test_an_unreachable_scanner_refuses_the_file(): void
    {
        $this->expectException(MultiStorageException::class);

        (new ClamAvScanner('tcp://127.0.0.1:1', 2))->scan(fopen('php://temp', 'r+'));
    }

    public function test_a_configured_address_binds_the_scanner(): void
    {
        $this->assertFalse($this->app->bound(FileScanner::class));

        config()->set('laranail.multistorage.uploads.clamav.address', 'tcp://127.0.0.1:3310');
        $this->app->getProvider(\Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider::class)->packageBooted();

        $this->assertInstanceOf(ClamAvScanner::class, $this->app->make(FileScanner::class));
    }
}
