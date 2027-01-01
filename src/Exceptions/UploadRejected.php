<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Exceptions;

use Illuminate\Http\JsonResponse;

/**
 * An upload or download refused by a rule. $reason is a stable machine-readable word, and the
 * message is safe to show to the client: it never carries a path, a credential or a provider error.
 */
final class UploadRejected extends MultiStorageException
{
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'reason' => $this->reason], $this->status);
    }
}
