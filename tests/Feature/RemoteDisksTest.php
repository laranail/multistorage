<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Throwable;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Contracts\MultiStorageInterface;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

/**
 * The FTP and SFTP disks against real servers. Run it through tests/servers.py (see CONTRIBUTING.md), which starts
 * them and passes their settings in MULTISTORAGE_TEST_SERVERS; without it these tests are skipped.
 */
final class RemoteDisksTest extends TestCase
{
    #[TestWith(['ftp', MultiStorageDiskEnum::FTP])]
    #[TestWith(['ftps', MultiStorageDiskEnum::FTP])]
    #[TestWith(['sftp', MultiStorageDiskEnum::SFTP])]
    #[TestWith(['sftp with a key', MultiStorageDiskEnum::SFTP])]
    public function test_every_operation_reaches_the_server(string $server, MultiStorageDiskEnum $disk): void
    {
        $storage = $this->disk($disk, $this->settings($server));
        $folder = Str::lower(Str::random(8));
        $binary = random_bytes(300_000);

        $this->assertFalse($storage->exists("{$folder}/a.txt"));
        $this->assertNull($storage->retrieve("{$folder}/a.txt"));
        $this->assertSame([], $storage->fetchFileInfo("{$folder}/a.txt"));

        $storage->upload("{$folder}/a.txt", 'first');
        $this->assertSame('first', $storage->retrieve("{$folder}/a.txt"));
        $storage->update("{$folder}/a.txt", 'second');
        $this->assertSame('second', $storage->retrieve("{$folder}/a.txt"));

        $storage->upload("{$folder}/deep/er/b.bin", $binary);
        $info = $storage->fetchFileInfo("{$folder}/deep/er/b.bin");
        $this->assertSame(300_000, $info['size']);
        $this->assertEqualsWithDelta(time(), $info['last_modified'], 120);

        // A second connection sees the same bytes, so they were stored and not just remembered.
        $again = $this->disk($disk, $this->settings($server));
        $this->assertSame(md5($binary), md5((string) $again->retrieve("{$folder}/deep/er/b.bin")));

        $storage->copy("{$folder}/a.txt", "{$folder}/copy.txt");
        $storage->move("{$folder}/copy.txt", "{$folder}/moved.txt");
        $this->assertFalse($storage->exists("{$folder}/copy.txt"));
        $this->assertSame('second', $storage->retrieve("{$folder}/moved.txt"));

        $storage->copyTo($again, "{$folder}/deep/er/b.bin", "{$folder}/streamed.bin");
        $this->assertSame(md5($binary), md5((string) $storage->retrieve("{$folder}/streamed.bin")));

        $storage->delete("{$folder}/a.txt");
        $this->assertFalse($storage->exists("{$folder}/a.txt"));
    }

    #[TestWith(['ftp', MultiStorageDiskEnum::FTP])]
    #[TestWith(['ftps', MultiStorageDiskEnum::FTP])]
    #[TestWith(['sftp', MultiStorageDiskEnum::SFTP])]
    public function test_a_refused_password_is_reported(string $server, MultiStorageDiskEnum $disk): void
    {
        $settings = ['password' => Str::random(24)] + $this->settings($server);

        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessage("Could not write [a.txt] to the [{$disk->value}] disk");

        $this->disk($disk, $settings)->upload('a.txt', 'x');
    }

    public function test_an_unexpected_host_key_is_refused(): void
    {
        $settings = ['host_fingerprint' => implode(':', str_split(bin2hex(random_bytes(64)), 2))] + $this->settings('sftp');

        $this->expectException(MultiStorageException::class);

        $this->disk(MultiStorageDiskEnum::SFTP, $settings)->upload('a.txt', 'x');
    }

    #[TestWith(['ftp', MultiStorageDiskEnum::FTP])]
    #[TestWith(['sftp', MultiStorageDiskEnum::SFTP])]
    public function test_copying_a_missing_file_fails(string $server, MultiStorageDiskEnum $disk): void
    {
        $this->expectException(Throwable::class);

        $this->disk($disk, $this->settings($server))->copy(Str::random(8) . '.txt', 'b.txt');
    }

    private function settings(string $server): array
    {
        $servers = json_decode((string) getenv('MULTISTORAGE_TEST_SERVERS'), true);

        return $servers[$server] ?? $this->markTestSkipped('Run through tests/servers.py to start the servers.');
    }

    private function disk(MultiStorageDiskEnum $disk, array $settings): MultiStorageInterface
    {
        return MultiStorage::serviceFor($disk, ['config' => $settings]);
    }
}
