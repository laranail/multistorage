<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Contracts;

use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

/**
 * Bind one (ClamAV, a cloud scanner) to have every upload scanned before it is accepted. Unbound,
 * nothing is scanned.
 */
interface FileScanner
{
    /**
     * @param resource $stream the whole file
     *
     * @throws UploadRejected
     */
    public function scan($stream): void;
}
