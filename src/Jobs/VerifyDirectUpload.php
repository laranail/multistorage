<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Jobs;

use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Simtabi\Laranail\MultiStorage\Uploads\DirectUpload;

/** Assembles and verifies one direct upload outside the request, and records the outcome. */
final class VerifyDirectUpload implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $upload,
        public readonly ?string $userId,
        public int $timeout,
    ) {}

    public function handle(DirectUpload $uploads): void
    {
        $uploads->settle($this->upload, $this->userId);
    }

    /** Also covers a worker that was killed, so the next request starts a new job. */
    public function failed(?Throwable $e): void
    {
        app(DirectUpload::class)->forget($this->upload, $this->userId);
    }
}
