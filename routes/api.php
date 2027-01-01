<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\MultiStorage\Http\Controllers\UploadController;
use Simtabi\Laranail\MultiStorage\Http\Controllers\DownloadController;
use Simtabi\Laranail\MultiStorage\Http\Controllers\DirectUploadController;

Route::prefix((string) config('laranail.multistorage.http.prefix'))->name('laranail-multistorage.')->group(function (): void {
    Route::middleware((array) config('laranail.multistorage.http.upload_middleware'))->group(function (): void {
        Route::post('uploads', UploadController::class)->name('uploads.store');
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
