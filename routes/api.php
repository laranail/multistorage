<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\MultiStorage\Http\Controllers\UploadController;
use Simtabi\Laranail\MultiStorage\Http\Controllers\DownloadController;
use Simtabi\Laranail\MultiStorage\Http\Controllers\BatchUploadController;
use Simtabi\Laranail\MultiStorage\Http\Controllers\DirectUploadController;
use Simtabi\Laranail\MultiStorage\Http\Controllers\ChunkedUploadController;

Route::prefix((string) config('laranail.multistorage.http.prefix'))->name('laranail-multistorage.')->group(function (): void {
    Route::middleware((array) config('laranail.multistorage.http.upload_middleware'))->group(function (): void {
        Route::post('uploads', UploadController::class)->name('uploads.store');
        Route::post('uploads/batch', BatchUploadController::class)->name('uploads.batch');
        Route::post('uploads/chunked', [ChunkedUploadController::class, 'create'])->name('chunked.create');
        Route::post('uploads/chunked/chunk', [ChunkedUploadController::class, 'chunk'])->name('chunked.chunk');
        Route::post('uploads/chunked/status', [ChunkedUploadController::class, 'status'])->name('chunked.status');
        Route::post('uploads/chunked/complete', [ChunkedUploadController::class, 'complete'])->name('chunked.complete');
        Route::post('uploads/chunked/abort', [ChunkedUploadController::class, 'abort'])->name('chunked.abort');
        Route::post('uploads/direct', [DirectUploadController::class, 'create'])->name('direct.create');
        Route::post('uploads/direct/sign', [DirectUploadController::class, 'sign'])->name('direct.sign');
        Route::post('uploads/direct/parts', [DirectUploadController::class, 'parts'])->name('direct.parts');
        Route::post('uploads/direct/complete', [DirectUploadController::class, 'complete'])->name('direct.complete');
        Route::post('uploads/direct/abort', [DirectUploadController::class, 'abort'])->name('direct.abort');
    });

    Route::get('downloads/{token}', DownloadController::class)
        ->middleware((array) config('laranail.multistorage.http.download_middleware'))
        ->name('downloads.show');
});
