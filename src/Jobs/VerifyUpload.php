<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Jobs;

use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Container\Container;
use Simtabi\Laranail\MultiStorage\Contracts\VerifiableUpload;

/** Verifies one direct or chunked upload outside the request. */
final class VerifyUpload implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** @param class-string<VerifiableUpload> $uploader */
    public function __construct(
        public readonly string $uploader,
        public readonly string $upload,
        public readonly ?string $userId,
        public int $timeout,
    ) {}

    public function handle(Container $container): void
    {
        $container->make($this->uploader)->settle($this->upload, $this->userId);
    }

    public function failed(?Throwable $e): void
    {
        app($this->uploader)->abandon($this->upload, $this->userId);
    }
}
