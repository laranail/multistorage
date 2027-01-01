<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Aws\Result;
use Aws\MockHandler;
use DateTimeImmutable;
use Aws\CommandInterface;
use GuzzleHttp\Psr7\Utils;
use Aws\Api\DateTimeResult;
use Illuminate\Http\Request;
use Aws\S3\Exception\S3Exception;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Jobs\VerifyUpload;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Downloads\Downloader;
use Simtabi\Laranail\MultiStorage\Uploads\DirectUpload;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Contracts\UploadQuota;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

final class DirectUploadTest extends TestCase
{
    private const int PART = 5 * 1024 * 1024;

    private const int SIZE = self::PART + 100;

    private MockHandler $s3;

    /** @var list<array{string, array<string, mixed>}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->s3 = new MockHandler;
        config()->set('laranail.multistorage.services.all.amazon_s3.config', [
            'key'     => 'AKIDEXAMPLE',
            'secret'  => TestCredentials::secret('storage'),
            'bucket'  => 'acme',
            'root'    => 'tenant',
            'region'  => 'us-east-1',
            'options' => ['handler' => $this->s3],
        ]);
        Event::fake([UploadCompleted::class]);
    }

    public function test_the_whole_flow_signs_verifies_and_reports(): void
    {
        $started = $this->start();

        $this->assertSame(2, $started['parts']);
        $this->assertStringStartsWith('tenant/.pending/docs/', $this->calls[0][1]['Key']);

        $urls = $this->direct()->sign($started['upload'], [1, 2], 5);
        $this->assertStringContainsString('partNumber=2', $urls[2]);
        $this->assertStringContainsString('X-Amz-Expires=900', $urls[2]);
        $this->assertStringContainsString('/tenant/.pending/docs/', $urls[1]);

        $this->queueParts([self::PART, 100]);
        $this->queue('CompleteMultipartUpload');
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('GetObject', ['Body' => Utils::streamFor('plain text body')]);
        $this->queuePromotion();

        $file = $this->direct()->complete($started['upload'], 5);

        $this->assertSame(self::SIZE, $file->size);
        $this->assertStringStartsWith('docs/', $file->path);
        Event::assertDispatched(UploadCompleted::class);
        $this->assertSame(0, $this->s3->count());
    }

    public function test_an_oversized_part_aborts_before_assembly(): void
    {
        $started = $this->start();
        $this->queueParts([self::PART, 5000]);
        $this->queue('AbortMultipartUpload');
        $this->queue('DeleteObject');

        $this->assertReason('size', fn () => $this->direct()->complete($started['upload'], 5));
        $this->assertSame(0, $this->s3->count());
    }

    public function test_a_missing_part_is_retryable_and_keeps_the_upload(): void
    {
        $started = $this->start();
        $this->queueParts([self::PART]);

        $this->assertReason('incomplete', fn () => $this->direct()->complete($started['upload'], 5));
        $this->assertSame('ListParts', end($this->calls)[0]);
    }

    public function test_content_that_is_not_what_was_declared_is_deleted(): void
    {
        $started = $this->start();
        $this->queueParts([self::PART, 100]);
        $this->queue('CompleteMultipartUpload');
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('GetObject', ['Body' => Utils::streamFor('<?php system($_GET["c"]);')]);
        $this->queue('DeleteObject');

        $this->assertReason('type', fn () => $this->direct()->complete($started['upload'], 5));
        $this->assertSame('DeleteObject', end($this->calls)[0]);
        Event::assertNotDispatched(UploadCompleted::class);
    }

    public function test_completing_again_answers_and_never_deletes_the_accepted_file(): void
    {
        $started = $this->start();
        $this->queueParts([self::PART, 100]);
        $this->queue('CompleteMultipartUpload');
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('GetObject', ['Body' => Utils::streamFor('plain text body')]);
        $this->queuePromotion();
        $this->direct()->complete($started['upload'], 5);

        // The quota is full now and the application rewrote the file; neither may matter.
        $this->app->instance(UploadQuota::class, new class implements UploadQuota
        {
            public function check(?string $userId, int $bytes): void
            {
                throw new UploadRejected('quota', 'Full.', 403);
            }
        });
        $this->queueNoSuchUpload();
        $this->queue('HeadObject');
        $this->queue('HeadObject', ['ContentLength' => 7]);

        $this->assertSame(7, $this->direct()->complete($started['upload'], 5)->size);
        $this->assertSame(0, $this->s3->count());
        $this->assertNotContains('DeleteObject', array_slice(array_column($this->calls, 0), -2));
    }

    public function test_a_scanner_failure_leaves_only_a_pending_object_that_abort_removes(): void
    {
        $this->app->instance(FileScanner::class, new class implements FileScanner
        {
            public function scan($stream): void
            {
                throw new MultiStorageException('scanner down');
            }
        });
        $started = $this->start();
        $this->queueParts([self::PART, 100]);
        $this->queue('CompleteMultipartUpload');
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('GetObject', ['Body' => Utils::streamFor('plain text body')]);
        $this->queue('GetObject');

        try {
            $this->direct()->complete($started['upload'], 5);
            $this->fail('The file was accepted.');
        } catch (MultiStorageException) {
        }

        $this->assertNotContains('CopyObject', array_column($this->calls, 0));
        $this->queueNoSuchUpload();
        $this->queue('DeleteObject');
        $this->direct()->abort($started['upload'], 5);

        $this->assertStringStartsWith('tenant/.pending/docs/', end($this->calls)[1]['Key']);
    }

    public function test_a_grant_has_no_more_uploads_unfinished_than_its_files(): void
    {
        $profile = UploadProfile::make()->disk(MultiStorageDiskEnum::AMAZON_S3)->allowedMimeTypes(['text/plain'])->maxFiles(1);
        $grant = $this->app->make(SealedToken::class)->grant($profile, 5);
        $this->queue('CreateMultipartUpload', ['UploadId' => 'u1']);
        $first = $this->direct()->create($grant, 'a.txt', 10, 'text/plain', 5);

        $this->assertReason('files', fn () => $this->direct()->create($grant, 'b.txt', 10, 'text/plain', 5));

        $this->queue('AbortMultipartUpload');
        $this->direct()->abort($first['upload'], 5);
        $this->queue('CreateMultipartUpload', ['UploadId' => 'u2']);
        $this->direct()->create($grant, 'b.txt', 10, 'text/plain', 5);
        $this->assertSame(0, $this->s3->count());
    }

    public function test_the_stored_extension_follows_the_type(): void
    {
        $this->queue('CreateMultipartUpload', ['UploadId' => 'u1']);
        $this->direct()->create($this->grant(), 'page.shtml', 10, 'text/plain', 5);

        $this->assertStringEndsWith('.txt', $this->calls[0][1]['Key']);
    }

    public function test_a_queued_profile_verifies_in_a_job_and_reports_on_the_next_ask(): void
    {
        Bus::fake();
        $started = $this->start(queued: true);

        $this->assertNull($this->direct()->finish($started['upload'], 5));
        $this->assertNull($this->direct()->finish($started['upload'], 5));
        Bus::assertDispatchedTimes(VerifyUpload::class, 1);

        $this->queueParts([self::PART, 100]);
        $this->queue('CompleteMultipartUpload');
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('GetObject', ['Body' => Utils::streamFor('plain text body')]);
        $this->queuePromotion();
        Bus::dispatched(VerifyUpload::class)->first()->handle($this->app);

        $this->assertSame(self::SIZE, $this->direct()->finish($started['upload'], 5)->size);
        $this->assertSame(0, $this->s3->count());
    }

    public function test_a_queued_refusal_is_reported_and_a_dead_job_can_start_again(): void
    {
        Bus::fake();
        $started = $this->start(queued: true);
        $this->direct()->finish($started['upload'], 5);
        $job = Bus::dispatched(VerifyUpload::class)->first();

        $job->failed(null);
        $this->assertReason('unavailable', fn () => $this->direct()->finish($started['upload'], 5));
        $this->assertNull($this->direct()->finish($started['upload'], 5));
        Bus::assertDispatchedTimes(VerifyUpload::class, 2);

        $this->queueParts([self::PART, 5000]);
        $this->queue('AbortMultipartUpload');
        $this->queue('DeleteObject');
        $job->handle($this->app);

        $this->assertReason('size', fn () => $this->direct()->finish($started['upload'], 5));
    }

    public function test_an_upload_cancelled_while_it_is_verified_is_not_accepted(): void
    {
        $started = $this->start();
        $this->queue('AbortMultipartUpload');
        $this->direct()->abort($started['upload'], 5);

        $this->queueParts([self::PART, 100]);
        $this->queue('CompleteMultipartUpload');
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('GetObject', ['Body' => Utils::streamFor('plain text body')]);
        $this->queue('DeleteObject');
        $this->queue('DeleteObject');

        $this->assertReason('gone', fn () => $this->direct()->complete($started['upload'], 5));
        $this->assertNotContains('CopyObject', array_column($this->calls, 0));
    }

    public function test_a_config_file_published_before_a_setting_existed_still_works(): void
    {
        config()->set('laranail.multistorage.uploads.defaults', array_diff_key(
            config('laranail.multistorage.uploads.defaults'),
            ['queued' => 1, 'maxFiles' => 1],
        ));

        $this->assertTrue(UploadProfile::fromArray(UploadProfile::make()->queued()->toArray())->queued);
    }

    public function test_pruning_a_bucket_touches_only_old_pending_uploads(): void
    {
        Storage::fake('local');
        $old = new DateTimeImmutable('-3 days');
        $new = new DateTimeImmutable('-1 hour');
        $this->queue('ListObjectsV2', ['IsTruncated' => false]); // the chunk sweep
        $this->queue('ListMultipartUploads', ['IsTruncated' => false, 'Uploads' => [
            ['Key' => 'tenant/.pending/a.txt', 'UploadId' => 'u1', 'Initiated' => $old],
            ['Key' => 'tenant/.pending/b.txt', 'UploadId' => 'u2', 'Initiated' => $new],
        ]]);
        $this->queue('AbortMultipartUpload');
        $this->queue('ListObjectsV2', ['IsTruncated' => false, 'Contents' => [
            ['Key' => 'tenant/.pending/c.txt', 'LastModified' => $old],
            ['Key' => 'tenant/.pending/d.txt', 'LastModified' => $new],
        ]]);
        $this->queue('DeleteObject');

        $this->artisan('laranail::multistorage.prune-uploads', ['--disk' => ['amazon_s3']])->assertSuccessful();

        $this->assertSame('tenant/.pending/', $this->calls[1][1]['Prefix']);
        $this->assertSame('u1', $this->calls[2][1]['UploadId']);
        $this->assertSame('tenant/.pending/c.txt', $this->calls[4][1]['Key']);
        $this->assertSame(0, $this->s3->count());
    }

    public function test_a_ranged_download_asks_the_bucket_for_only_that_range_under_the_root(): void
    {
        $this->queue('HeadObject');
        $this->queue('HeadObject', ['ContentLength' => 10]);
        $this->queue('HeadObject', ['LastModified' => new DateTimeResult]);
        $this->queue('HeadObject', ['ContentType' => 'text/plain']);
        $this->queue('GetObject', ['Body' => Utils::streamFor('234')]);

        $request = Request::create('/');
        $request->headers->set('Range', 'bytes=2-4');
        $response = $this->app->make(Downloader::class)->from('amazon_s3')->file('docs/a.txt')->response($request);
        ob_start();
        $response->sendContent();

        $this->assertSame('234', ob_get_clean());
        $this->assertSame(['tenant/docs/a.txt', 'bytes=2-4'], [end($this->calls)[1]['Key'], end($this->calls)[1]['Range']]);
    }

    public function test_tokens_are_bound_to_their_user_type_and_lifetime(): void
    {
        $started = $this->start();
        $grant = $this->grant();

        $this->assertReason('token', fn () => $this->direct()->sign($started['upload'], [1], 6));
        $this->assertReason('token', fn () => $this->direct()->sign($started['upload'], [1]));
        $this->assertReason('token', fn () => $this->direct()->sign($grant, [1], 5));
        $this->assertReason('token', fn () => $this->direct()->sign(substr_replace($started['upload'], '!!!!', 60, 4), [1], 5));

        $this->travel(2)->days();
        $this->assertReason('expired', fn () => $this->direct()->sign($started['upload'], [1], 5));
    }

    #[TestWith([[0]])]
    #[TestWith([[3]])]
    #[TestWith([[]])]
    public function test_only_parts_of_this_upload_are_signed(array $numbers): void
    {
        $started = $this->start();

        $this->assertReason('parts', fn () => $this->direct()->sign($started['upload'], $numbers, 5));
    }

    public function test_a_declared_file_outside_the_profile_never_reaches_the_bucket(): void
    {
        $this->assertReason('type', fn () => $this->direct()->create($this->grant(), 'a.bin', 10, 'application/x-msdownload', 5));
        $this->assertReason('size', fn () => $this->direct()->create($this->grant(), 'a.txt', 1 << 40, 'text/plain', 5));
        $this->assertSame([], $this->calls);
    }

    public function test_a_disk_without_multipart_is_refused(): void
    {
        $grant = $this->app->make(SealedToken::class)->grant(UploadProfile::make()->disk(MultiStorageDiskEnum::LOCAL_DISK), 5);

        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessage('does not support direct uploads');

        $this->direct()->create($grant, 'a.txt', 10, 'text/plain', 5);
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
    }

    private function direct(): DirectUpload
    {
        return $this->app->make(DirectUpload::class);
    }

    private function grant(bool $queued = false): string
    {
        $profile = UploadProfile::make()->disk(MultiStorageDiskEnum::AMAZON_S3)->folder('docs')
            ->allowedMimeTypes(['text/plain'])->partSize(self::PART)->queued($queued);

        return $this->app->make(SealedToken::class)->grant($profile, 5);
    }

    /** @return array{upload: string, parts: int} */
    private function start(bool $queued = false): array
    {
        $this->queue('CreateMultipartUpload', ['UploadId' => 'u1']);

        return $this->direct()->create($this->grant($queued), 'notes.txt', self::SIZE, 'text/plain', 5);
    }

    private function queue(string $name, array $result = []): void
    {
        $this->s3->append(function (CommandInterface $command) use ($name, $result): Result {
            $this->assertSame($name, $command->getName());
            $this->calls[] = [$command->getName(), $command->toArray()];

            return new Result($result);
        });
    }

    /** The SDK's server-side copy into place, then removal of the pending object. */
    private function queuePromotion(): void
    {
        $this->queue('HeadObject', ['ContentLength' => self::SIZE]);
        $this->queue('CopyObject');
        $this->queue('DeleteObject');
    }

    private function queueNoSuchUpload(): void
    {
        $this->s3->append(static fn (CommandInterface $c) => throw new S3Exception('gone', $c, ['code' => 'NoSuchUpload']));
    }

    /** @param list<int> $sizes */
    private function queueParts(array $sizes): void
    {
        $this->queue('ListParts', ['IsTruncated' => false, 'Parts' => array_map(
            static fn (int $size, int $i): array => ['PartNumber' => $i + 1, 'Size' => $size, 'ETag' => '"e' . $i . '"'],
            $sizes,
            array_keys($sizes),
        )]);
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
