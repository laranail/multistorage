<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use InvalidArgumentException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Support\SafePath;
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Contracts\UploadQuota;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

final class UploadTest extends TestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Event::fake([UploadCompleted::class]);
    }

    public function test_a_valid_file_is_stored_under_a_generated_name(): void
    {
        $file = $this->uploader()->forUser(7)->store($this->file('Holiday Photo.png', (string) base64_decode(self::PNG), 'image/png'));

        $this->assertMatchesRegularExpression('#^uploads/[0-9a-f-]{36}\.png$#', $file->path);
        $this->assertSame('Holiday Photo.png', $file->name);
        $this->assertSame('image/png', $file->mime);
        Storage::disk('local')->assertExists($file->path);
        Event::assertDispatched(UploadCompleted::class, fn (UploadCompleted $e) => $e->userId === '7');
    }

    #[TestWith(['photo.png', '<?php echo 1;', 'image/png', 'type'])]
    #[TestWith(['shell.php.txt', 'hello', 'text/plain', 'extension'])]
    #[TestWith(['shell.phtml', 'hello', 'text/plain', 'extension'])]
    #[TestWith(['page.txt', '<!DOCTYPE html><html><script>x()</script></html>', 'text/plain', 'type'])]
    #[TestWith(['empty.txt', '', 'text/plain', 'size'])]
    public function test_bad_files_are_refused_and_nothing_is_written(string $name, string $content, string $mime, string $reason): void
    {
        try {
            $this->uploader()->store($this->file($name, $content, $mime));
            $this->fail('accepted');
        } catch (UploadRejected $e) {
            $this->assertSame($reason, $e->reason);
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(UploadCompleted::class);
    }

    public function test_synonyms_are_understood_and_a_junk_declared_type_is_harmless(): void
    {
        $zip = "PK\x05\x06" . str_repeat("\0", 18);

        $this->assertSame('application/zip', $this->uploader()->store($this->file('a.zip', $zip, 'application/x-zip-compressed'))->mime);
        $this->assertSame('image/png', $this->uploader()->store($this->file('a.png', (string) base64_decode(self::PNG), 'not a type'))->mime);
    }

    public function test_comma_separated_text_is_still_a_text_file(): void
    {
        $stored = $this->uploader()->store($this->file('notes.txt', "a,b,c\n1,2,3\n4,5,6\n", 'text/plain'));

        $this->assertSame('text/plain', $stored->mime);
    }

    public function test_a_folder_on_the_shared_service_does_not_leak_into_the_upload(): void
    {
        $this->app->make(MultiStorage::class)->getService()->setFolder('someone-else');

        $stored = $this->uploader()->store($this->file('a.txt', 'hello', 'text/plain'));

        Storage::disk('local')->assertExists($stored->path);
    }

    public function test_a_wildcard_never_admits_a_type_a_browser_executes(): void
    {
        $profile = UploadProfile::make()->allowedMimeTypes(['image/*'])->blockedExtensions([]);
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>x()</script></svg>';

        $this->expectException(UploadRejected::class);
        $this->uploader()->using($profile)->store($this->file('a.svg', $svg, 'image/svg+xml'));
    }

    public function test_size_pixels_checksum_quota_and_scanner_each_refuse(): void
    {
        $png = (string) base64_decode(self::PNG);
        $quota = new class implements UploadQuota
        {
            public function check(?string $userId, int $bytes): void
            {
                throw new UploadRejected('quota', 'Full.', 403);
            }
        };
        $scanner = new class implements FileScanner
        {
            public function scan($stream): void
            {
                throw new UploadRejected('infected', 'No.');
            }
        };

        $this->assertReason('size', fn () => $this->uploader()->using(UploadProfile::make()->maxSize(10))->store($this->file('a.png', $png, 'image/png')));
        $this->assertReason('checksum', fn () => $this->uploader()->expectSha256(str_repeat('0', 64))->store($this->file('a.png', $png, 'image/png')));

        $this->app->instance(FileScanner::class, $scanner);
        $this->assertReason('infected', fn () => $this->uploader()->store($this->file('a.png', $png, 'image/png')));

        $this->app->instance(UploadQuota::class, $quota);
        $this->assertReason('quota', fn () => $this->uploader()->store($this->file('a.png', $png, 'image/png')));

        $wide = substr_replace($png, pack('NN', 10000, 10000), 16, 8);
        $this->assertReason('image', fn () => $this->uploader()->store($this->file('a.png', $wide, 'image/png')));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith([['allowedMimeTypes' => []]])]
    #[TestWith([['allowedMimeTypes' => ['*/*']]])]
    #[TestWith([['partSize' => 1]])]
    #[TestWith([['maxSize' => 0]])]
    #[TestWith([['folder' => '../x']])]
    #[TestWith([['disk' => 'nowhere']])]
    #[TestWith([['concurency' => 2]])]
    public function test_a_profile_refuses_unsafe_or_unknown_settings(array $values): void
    {
        $this->expectException($values === ['folder' => '../x'] ? UploadRejected::class : InvalidArgumentException::class);

        UploadProfile::fromArray($values);
    }

    public function test_a_profile_is_immutable_and_round_trips(): void
    {
        $base = UploadProfile::make();
        $changed = $base->folder('a/b')->withChecksum();

        $this->assertSame('uploads', $base->folder);
        $this->assertEquals($changed, UploadProfile::fromArray($changed->toArray()));
    }

    #[TestWith(['../secret'])]
    #[TestWith(['a/../../b'])]
    #[TestWith(['a\\..\\b'])]
    #[TestWith(['a/.hidden'])]
    #[TestWith(["a\0b"])]
    #[TestWith([''])]
    public function test_unsafe_paths_are_refused(string $path): void
    {
        $this->expectException(UploadRejected::class);

        SafePath::relative($path);
    }

    public function test_client_filenames_are_cleaned(): void
    {
        $this->assertSame('passwd', SafePath::filename('../../etc/passwd'));
        $this->assertSame('ab.txt', SafePath::filename("a\r\nb.txt"));
        $this->assertSame('file', SafePath::filename('...'));
        $this->assertSame(200, mb_strlen(SafePath::filename(str_repeat('é', 400) . '.pdf')));
    }

    private function uploader(): Uploader
    {
        return $this->app->make(Uploader::class);
    }

    private function file(string $name, string $content, string $mime): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function assertReason(string $reason, callable $act): void
    {
        try {
            $act();
            $this->fail("expected [{$reason}]");
        } catch (UploadRejected $e) {
            $this->assertSame($reason, $e->reason);
        }
    }
}
