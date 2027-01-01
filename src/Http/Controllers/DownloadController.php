<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Simtabi\Laranail\MultiStorage\Downloads\Downloader;

final readonly class DownloadController
{
    public function __construct(private Downloader $downloader) {}

    public function __invoke(Request $request, string $token): StreamedResponse
    {
        return $this->downloader->fromToken($token, $request->user()?->getAuthIdentifier())->response($request);
    }
}
