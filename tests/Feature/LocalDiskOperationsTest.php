<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Mockery;
use LogicException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Support\TinifyCompressor;
use Simtabi\Laranail\MultiStorage\Contracts\ImageCompressor;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Services\Disks\LocalStorageService;

/**
 * Every operation of the shared template, end to end on the host's local disk. Until 2026-10 the
 * local service did not load, and the other disks' operations were no-ops.
 */
final class LocalDiskOperationsTest extends TestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\0\0\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_upload_retrieve_update_and_delete(): void
    {
        $storage = $this->storage();

        $storage->upload('notes/a.txt', 'first');
        $this->assertTrue($storage->exists('notes/a.txt'));
        $this->assertSame('first', $storage->retrieve('notes/a.txt'));

        $storage->update('notes/a.txt', 'second');
        $this->assertSame('second', Storage::disk('local')->get('notes/a.txt'));

        $storage->delete('notes/a.txt');
        $this->assertFalse($storage->exists('notes/a.txt'));
        $this->assertNull($storage->retrieve('notes/a.txt'));
    }

    public function test_copy_move_and_rename(): void
    {
        $storage = $this->storage()->upload('a.txt', 'x');

        $storage->copy('a.txt', 'b.txt')->move('b.txt', 'c.txt')->rename('c.txt', 'd.txt');

        $this->assertSame(['a.txt', 'd.txt'], Storage::disk('local')->allFiles());
    }

    public function test_the_folder_prefixes_every_path(): void
    {
        $storage = $this->storage()->setFolder('/uploads/');

        $storage->upload('avatar.txt', 'x')->copy('avatar.txt', 'copy.txt');

        $this->assertSame('uploads/', $storage->getFolder());
        $this->assertSame(['uploads/avatar.txt', 'uploads/copy.txt'], Storage::disk('local')->allFiles());
        $this->assertTrue($storage->exists('avatar.txt'));
    }

    public function test_an_empty_folder_means_the_configured_root_folder(): void
    {
        config()->set('laranail.multistorage.root_folder_name', 'kabati');

        $this->storage()->setFolder()->upload('a.txt', 'x');

        $this->assertSame(['kabati/a.txt'], Storage::disk('local')->allFiles());
    }

    public function test_no_folder_leaves_paths_where_they_were(): void
    {
        $this->storage()->upload('a.txt', 'x');

        $this->assertSame(['a.txt'], Storage::disk('local')->allFiles());
    }

    public function test_uploads_an_uploaded_file(): void
    {
        $this->storage()->upload('docs/report.txt', UploadedFile::fake()->createWithContent('report.txt', 'quarterly'));

        $this->assertSame('quarterly', Storage::disk('local')->get('docs/report.txt'));
    }

    public function test_the_disk_setting_selects_another_host_disk(): void
    {
        $storage = MultiStorage::serviceFor(MultiStorageDiskEnum::LOCAL_DISK, ['config' => ['disk' => 'public']]);

        $storage->upload('a.txt', 'x');

        $this->assertTrue(Storage::disk('public')->exists('a.txt'));
        $this->assertFalse(Storage::disk('local')->exists('a.txt'));
    }

    public function test_copy_to_another_disk_streams_the_file(): void
    {
        $from = $this->storage()->upload('a.txt', 'payload');
        $to = MultiStorage::serviceFor(MultiStorageDiskEnum::LOCAL_DISK, ['config' => ['disk' => 'public']])->setFolder('mirror');

        $from->copyTo($to, 'a.txt');
        $this->assertSame('payload', Storage::disk('public')->get('mirror/a.txt'));
        $this->assertTrue($from->exists('a.txt'));

        $from->moveTo($to, 'a.txt', 'b.txt');
        $this->assertSame('payload', Storage::disk('public')->get('mirror/b.txt'));
        $this->assertFalse($from->exists('a.txt'));
    }

    public function test_file_info(): void
    {
        $storage = $this->storage()->upload('a.txt', 'hello');

        $info = $storage->fetchFileInfo('a.txt');

        $this->assertSame(5, $info['size']);
        $this->assertSame('text/plain', $info['mimetype']);
        $this->assertSame('local', $info['disk']);
        $this->assertIsInt($info['last_modified']);
        $this->assertSame([], $storage->fetchFileInfo('missing.txt'));
    }

    public function test_save_file_keeps_its_three_naming_modes(): void
    {
        $storage = $this->storage();

        $hashed = $storage->saveFile('img/photo.png', 'x');
        $this->assertMatchesRegularExpression('#^img/[A-Za-z0-9]{40}\.png$#', $hashed['path']);

        $first = $storage->saveFile('img/photo.png', 'x', keepOriginalName: true);
        $second = $storage->saveFile('img/photo.png', 'y', keepOriginalName: true);
        $this->assertSame(['img/photo.png', 'img/photo-1.png'], [$first['path'], $second['path']]);

        $over = $storage->saveFile('img/photo.png', 'z', keepOriginalName: true, overwriteIfExists: true);
        $this->assertSame('img/photo.png', $over['path']);
        $this->assertSame('z', Storage::disk('local')->get('img/photo.png'));
    }

    public function test_compression_runs_images_through_the_compressor_only(): void
    {
        $compressor = new class implements ImageCompressor
        {
            public int $calls = 0;

            public function compress(string $content): string
            {
                $this->calls++;

                return 'small';
            }
        };

        $storage = $this->storage()->setCompressor($compressor)->withCompression();

        $storage->upload('a.png', self::PNG)->upload('a.txt', 'not an image');

        $this->assertSame(1, $compressor->calls);
        $this->assertSame('small', Storage::disk('local')->get('a.png'));
        $this->assertSame('not an image', Storage::disk('local')->get('a.txt'));
    }

    public function test_compression_is_off_by_default(): void
    {
        $this->app->instance(ImageCompressor::class, new class implements ImageCompressor
        {
            public function compress(string $content): string
            {
                throw new LogicException('compressed without being asked');
            }
        });

        $this->storage()->upload('a.png', self::PNG);

        $this->assertSame(self::PNG, Storage::disk('local')->get('a.png'));
    }

    public function test_compression_without_a_key_says_so(): void
    {
        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessage('no TinyPNG key is set');

        $this->storage()->setCompressor(new TinifyCompressor(''))->withCompression()->upload('a.png', self::PNG);
    }

    /** A host disk configured with `throw => false` reports a failed write as false, not an exception. */
    public function test_a_write_reported_as_failed_raises(): void
    {
        $refusing = Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $refusing->shouldReceive('put')->andReturnFalse();
        Storage::set('readonly', $refusing);

        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessage('Could not write [a.txt] to the [local] disk.');

        MultiStorage::serviceFor(MultiStorageDiskEnum::LOCAL_DISK, ['config' => ['disk' => 'readonly']])->upload('a.txt', 'x');
    }

    public function test_the_container_binds_tinify_with_the_configured_key(): void
    {
        $this->assertInstanceOf(TinifyCompressor::class, $this->app->make(ImageCompressor::class));
    }

    private function storage(): LocalStorageService
    {
        $service = (new MultiStorage(MultiStorageDiskEnum::LOCAL_DISK))->getService();
        $this->assertInstanceOf(LocalStorageService::class, $service);

        return $service;
    }
}
