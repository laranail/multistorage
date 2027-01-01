<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Contracts;

/** An upload that the queued job can finish. */
interface VerifiableUpload
{
    /** Complete the upload and record the outcome. */
    public function settle(string $upload, ?string $userId): void;

    /** Record that the job died. */
    public function abandon(string $upload, ?string $userId): void;
}
