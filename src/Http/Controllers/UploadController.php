<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Simtabi\Laranail\MultiStorage\Uploads\Uploader;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Http\Requests\FileRequest;

final readonly class UploadController
{
    public function __construct(
        private Uploader $uploader,
        private SealedToken $tokens,
    ) {}

    public function __invoke(FileRequest $request): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        $grant = $this->tokens->open('grant', $request->string('token')->toString(), $userId);

        $file = $this->uploader
            ->using(UploadProfile::fromArray($grant['profile']))
            ->forUser($userId)
            ->under($grant['id'] ?? null)
            ->expectSha256($request->filled('sha256') ? $request->string('sha256')->toString() : null)
            ->store($request->file('file'));

        return new JsonResponse($file->toArray(), 201);
    }
}
