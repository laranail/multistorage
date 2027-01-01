<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Exceptions;

use League\Flysystem\FilesystemException;

/**
 * A disk operation failed; the disk's own exception is getPrevious(). It is also a Flysystem
 * FilesystemException, so code that already catches that keeps working.
 */
final class FileOperationFailed extends MultiStorageException implements FilesystemException {}
