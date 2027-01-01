<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use stdClass;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;
use Simtabi\Laranail\MultiStorage\Jobs\VerifyUpload;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Events\UploadAborted;
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;
use Simtabi\Laranail\MultiStorage\Events\UploadStarted;
use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Uploads\ChunkedUpload;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Events\UploadCompleted;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Notifications\UploadRefusedNotification;

final class ChunkedAndBatchUploadTest extends TestCase
{
    private const int CHUNK = 65536;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Event::fake([UploadStarted::class, UploadCompleted::class, UploadAborted::class]);
        config()->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
    }

    public function test_chunks_sent_in_any_order_are_joined_verified_and_stored_once(): void
    {
        $body = str_repeat("plain line of text\n", 8000);
        $started = $this->start($body);
        $this->assertSame(3, $started['chunks']);

        foreach ([3, 1] as $number) {
            $this->send($started, $number, $body);
        }

        $this->assertSame(['received' => [1, 3], 'done' => false], $this->chunked()->received($started['upload']));
        $this->assertReason('incomplete', fn () => $this->chunked()->complete($started['upload']));

        $this->send($started, 2, $body);
        $file = $this->chunked()->complete($started['upload']);

        $this->assertSame($body, Storage::disk('local')->get($file->path));
        $this->assertSame([], Storage::disk('local')->allFiles(ChunkedUpload::DIRECTORY));
        $this->assertSame($file->path, $this->chunked()->complete($started['upload'])->path);
        $this->chunked()->abort($started['upload']);
        Storage::disk('local')->assertExists($file->path);
        Event::assertDispatchedTimes(UploadStarted::class, 1);
        Event::assertDispatchedTimes(UploadCompleted::class, 1);
        Event::assertNotDispatched(UploadAborted::class);
    }

    public function test_a_chunk_of_the_wrong_size_or_number_is_not_kept(): void
    {
        $body = str_repeat('a', self::CHUNK + 10);
        $started = $this->start($body);

        $this->assertReason('size', fn () => $this->chunked()->put($started['upload'], 2, $this->temporary(str_repeat('a', 11))));
        $this->assertReason('parts', fn () => $this->chunked()->put($started['upload'], 3, $this->temporary('a')));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_joined_file_that_fails_a_check_is_discarded(): void
    {
        $body = '<?php echo 1;' . str_repeat(' ', 100);
        $started = $this->start($body);
        $this->send($started, 1, $body);

        $this->assertReason('type', fn () => $this->chunked()->complete($started['upload']));
        $this->assertReason('gone', fn () => $this->send($started, 1, $body));
        $this->assertReason('gone', fn () => $this->chunked()->received($started['upload']));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_abort_removes_the_chunks_and_closes_the_upload(): void
    {
        $started = $this->start('hello');
        $this->send($started, 1, 'hello');

        $this->chunked()->abort($started['upload']);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertReason('gone', fn () => $this->send($started, 1, 'hello'));
        $this->assertReason('gone', fn () => $this->chunked()->complete($started['upload']));
        Event::assertDispatched(UploadAborted::class);
    }

    public function test_a_queued_chunked_upload_reports_a_missing_chunk_once_then_finishes(): void
    {
        Bus::fake();
        $started = $this->start('hello', queued: true);

        $this->assertNull($this->chunked()->finish($started['upload']));
        $this->runLastJob();
        $this->assertReason('incomplete', fn () => $this->chunked()->finish($started['upload']));

        $this->send($started, 1, 'hello');
        $this->assertNull($this->chunked()->finish($started['upload']));
        $this->runLastJob();

        $this->assertSame(5, $this->chunked()->finish($started['upload'])->size);
    }

    public function test_the_routes_take_chunks_and_a_batch(): void
    {
        $token = $this->grant();
        $this->withoutMiddleware();
        $this->app->make('router')->getRoutes();
        config()->set('laranail.multistorage.http.enabled', true);
        require dirname(__DIR__, 2) . '/routes/api.php';

        $up = $this->postJson('laranail/multistorage/uploads/chunked', ['token' => $token, 'name' => 'a.txt', 'size' => 5, 'type' => 'text/plain'])->assertCreated()->json('upload');
        $this->post('laranail/multistorage/uploads/chunked/chunk', ['token' => $up, 'number' => 1, 'chunk' => UploadedFile::fake()->createWithContent('chunk', 'hello')])->assertNoContent();
        $this->postJson('laranail/multistorage/uploads/chunked/status', ['token' => $up])->assertExactJson(['received' => [1], 'done' => false]);
        $this->postJson('laranail/multistorage/uploads/chunked/complete', ['token' => $up])->assertOk()->assertJsonPath('size', 5);

        $this->post('laranail/multistorage/uploads/batch', ['token' => $token, 'files' => [
            UploadedFile::fake()->createWithContent('good.txt', 'plain text'),
            UploadedFile::fake()->createWithContent('bad.php', 'x'),
        ]])->assertOk()->assertJsonCount(1, 'stored')->assertJsonPath('refused.0.name', 'bad.php')->assertJsonPath('refused.0.reason', 'extension');
    }

    public function test_store_many_keeps_going_past_a_refused_file(): void
    {
        $result = $this->app->make(Uploader::class)->storeMany([
            $this->temporary('one', 'one.txt'),
            $this->temporary('', 'empty.txt'),
            $this->temporary('two', 'two.txt'),
        ]);

        $this->assertCount(2, $result['stored']);
        $this->assertSame('size', $result['refused'][0]['reason']);
    }

    public function test_malware_is_mailed_once_per_window_and_other_refusals_are_not(): void
    {
        Notification::fake();
        config()->set('laranail.multistorage.uploads.alerts.mail', 'security@example.test');
        $this->app->instance(FileScanner::class, new class implements FileScanner
        {
            public function scan($stream): void
            {
                throw new UploadRejected('malware', 'The file was refused by the virus scanner.');
            }
        });

        $result = $this->app->make(Uploader::class)->storeMany([
            $this->temporary('', 'empty.txt'),
            $this->temporary('some text', 'see http--evil.example.txt'),
            $this->temporary('more text', 'again.txt'),
        ]);

        $this->assertSame(['size', 'malware', 'malware'], array_column($result['refused'], 'reason'));
        Notification::assertSentOnDemandTimes(UploadRefusedNotification::class, 1);
    }

    public function test_the_alert_mail_strips_markup_from_the_client_name(): void
    {
        $mail = (new UploadRefusedNotification(new UploadRefused('malware', 'Refused.', '[click](https://x.test)<b>.txt', null)))->toMail(new stdClass);

        $this->assertStringNotContainsString('](', implode(' ', $mail->introLines));
        $this->assertStringNotContainsString('<', implode(' ', $mail->introLines));
    }

    public function test_pruning_removes_only_old_chunked_uploads(): void
    {
        $disk = Storage::disk('local');
        $disk->put(ChunkedUpload::DIRECTORY . '/old/1', 'x');
        $disk->put(ChunkedUpload::DIRECTORY . '/new/1', 'x');
        $disk->put('uploads/kept.txt', 'x');
        touch($disk->path(ChunkedUpload::DIRECTORY . '/old/1'), time() - 3 * 86400);
        touch($disk->path('uploads/kept.txt'), time() - 3 * 86400);

        $this->artisan('laranail::multistorage.prune-uploads')->assertSuccessful();

        $this->assertSame([ChunkedUpload::DIRECTORY . '/new/1', 'uploads/kept.txt'], $disk->allFiles());
    }

    public function test_a_queued_upload_is_checked_by_the_request_when_no_worker_takes_it(): void
    {
        Bus::fake();
        config()->set('queue.default', 'database');
        config()->set('cache.default', 'file');
        $started = $this->start('hello', queued: true);
        $this->send($started, 1, 'hello');

        $this->assertNull($this->chunked()->finish($started['upload']));
        config()->set('laranail.multistorage.uploads.verify.fallback_after', 0);
        $this->assertNull($this->chunked()->finish($started['upload']));
        config()->set('laranail.multistorage.uploads.verify.fallback_after', 1);
        sleep(1);

        $this->assertSame(5, $this->chunked()->finish($started['upload'])->size);

        // The job turning up late changes nothing.
        $this->runLastJob();
        Event::assertDispatchedTimes(UploadCompleted::class, 1);
    }

    public function test_a_queued_upload_is_checked_at_once_when_no_worker_could_report_back(): void
    {
        Bus::fake();
        config()->set('queue.default', 'database');
        $started = $this->start('hello', queued: true);
        $this->send($started, 1, 'hello');

        $this->assertSame(5, $this->chunked()->finish($started['upload'])->size);
        Bus::assertNothingDispatched();
    }

    public function test_chunks_wait_on_the_destination_disk_and_are_pruned_there_without_a_list(): void
    {
        Storage::fake('elsewhere');
        config()->set('laranail.multistorage.services.all.local.config.disk', 'elsewhere');
        $started = $this->start('hello');
        $this->send($started, 1, 'hello');

        $chunks = Storage::disk('elsewhere')->allFiles(ChunkedUpload::DIRECTORY);
        $this->assertCount(1, $chunks);
        touch(Storage::disk('elsewhere')->path($chunks[0]), time() - 3 * 86400);

        $this->artisan('laranail::multistorage.prune-uploads')->assertSuccessful();

        $this->assertSame([], Storage::disk('elsewhere')->allFiles());
    }

    public function test_pruning_is_scheduled_daily_unless_turned_off(): void
    {
        $commands = static fn (Schedule $schedule): array => array_filter($schedule->events(), static fn ($event): bool => str_contains((string) $event->command, 'multistorage.prune-uploads'));

        $this->assertCount(1, $commands($this->app->make(Schedule::class)));

        config()->set('laranail.multistorage.uploads.prune', false);
        $this->app->forgetInstance(Schedule::class);

        $this->assertCount(0, $commands($this->app->make(Schedule::class)));
    }

    private function chunked(): ChunkedUpload
    {
        return $this->app->make(ChunkedUpload::class);
    }

    private function grant(bool $queued = false): string
    {
        $profile = UploadProfile::make()->allowedMimeTypes(['text/plain'])->chunkSize(self::CHUNK)->queued($queued);

        return $this->app->make(SealedToken::class)->grant($profile, null);
    }

    private function start(string $body, bool $queued = false): array
    {
        return $this->chunked()->create($this->grant($queued), 'notes.txt', strlen($body), 'text/plain');
    }

    private function send(array $started, int $number, string $body): void
    {
        $this->chunked()->put($started['upload'], $number, $this->temporary(substr($body, ($number - 1) * self::CHUNK, self::CHUNK)));
    }

    private function runLastJob(): void
    {
        Bus::dispatched(VerifyUpload::class)->last()->handle($this->app);
    }

    private function temporary(string $content, ?string $name = null): string
    {
        $directory = sys_get_temp_dir() . '/ms-' . bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents($path = $directory . '/' . ($name ?? 'chunk'), $content);

        return $path;
    }

    private function assertReason(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail("expected {$reason}");
        } catch (UploadRejected $e) {
            $this->assertSame($reason, $e->reason);
        }
    }
}
