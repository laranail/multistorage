<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Contracts;

use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

/** Bind one to limit how much a user may store. Unbound, there is no quota. */
interface UploadQuota
{
    /**
     * Called before an upload starts and again before it is accepted.
     *
     * @throws UploadRejected
     */
    public function check(?string $userId, int $bytes): void;
}
