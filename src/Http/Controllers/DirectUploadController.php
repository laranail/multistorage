<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Simtabi\Laranail\MultiStorage\Uploads\DirectUpload;
use Simtabi\Laranail\MultiStorage\Http\Requests\SignRequest;
use Simtabi\Laranail\MultiStorage\Http\Requests\CreateRequest;
use Simtabi\Laranail\MultiStorage\Http\Requests\GrantedRequest;

final readonly class DirectUploadController
{
    public function __construct(private DirectUpload $uploads) {}

    public function create(CreateRequest $request): JsonResponse
    {
        return new JsonResponse($this->uploads->create(
            $request->string('token')->toString(),
            $request->string('name')->toString(),
            $request->integer('size'),
            $request->string('type')->toString(),
            $request->user()?->getAuthIdentifier(),
        ), 201);
    }

    public function sign(SignRequest $request): JsonResponse
    {
        $parts = array_map(intval(...), array_values($request->array('parts')));

        return new JsonResponse(['urls' => $this->uploads->sign($request->string('token')->toString(), $parts, $request->user()?->getAuthIdentifier())]);
    }

    public function parts(GrantedRequest $request): JsonResponse
    {
        return new JsonResponse(['parts' => $this->uploads->parts($request->string('token')->toString(), $request->user()?->getAuthIdentifier())]);
    }

    public function complete(GrantedRequest $request): JsonResponse
    {
        $file = $this->uploads->finish($request->string('token')->toString(), $request->user()?->getAuthIdentifier());

        // 202: a queued job is still verifying; ask again.
        return $file === null
            ? new JsonResponse(['status' => 'verifying', 'retryAfter' => 2], 202)
            : new JsonResponse($file->toArray());
    }

    public function abort(GrantedRequest $request): JsonResponse
    {
        $this->uploads->abort($request->string('token')->toString(), $request->user()?->getAuthIdentifier());

        return new JsonResponse(null, 204);
    }
}
