<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Simtabi\Laranail\MultiStorage\Uploads\ChunkedUpload;
use Simtabi\Laranail\MultiStorage\Http\Requests\ChunkRequest;
use Simtabi\Laranail\MultiStorage\Http\Requests\CreateRequest;
use Simtabi\Laranail\MultiStorage\Http\Requests\GrantedRequest;

final readonly class ChunkedUploadController
{
    public function __construct(private ChunkedUpload $uploads) {}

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

    public function chunk(ChunkRequest $request): JsonResponse
    {
        $this->uploads->put($request->string('token')->toString(), $request->integer('number'), $request->file('chunk'), $request->user()?->getAuthIdentifier());

        return new JsonResponse(null, 204);
    }

    public function status(GrantedRequest $request): JsonResponse
    {
        return new JsonResponse($this->uploads->received($request->string('token')->toString(), $request->user()?->getAuthIdentifier()));
    }

    public function complete(GrantedRequest $request): JsonResponse
    {
        $file = $this->uploads->finish($request->string('token')->toString(), $request->user()?->getAuthIdentifier());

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
