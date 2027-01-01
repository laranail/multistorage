<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Http\Requests\BatchRequest;

final readonly class BatchUploadController
{
    public function __construct(
        private Uploader $uploader,
        private SealedToken $tokens,
    ) {}

    public function __invoke(BatchRequest $request): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        $grant = $this->tokens->open('grant', $request->string('token')->toString(), $userId);

        $result = $this->uploader
            ->using(UploadProfile::fromArray($grant['profile']))
            ->forUser($userId)
            ->under($grant['id'] ?? null)
            ->storeMany(array_values($request->file('files')));

        $result['stored'] = array_map(static fn ($file): array => $file->toArray(), $result['stored']);

        // 200 even with refusals: the body says which file went where.
        return new JsonResponse($result);
    }
}
