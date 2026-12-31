<?php

use App\Http\Controllers\Api\CertificateApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.token', 'throttle:60,1'])->group(function () {
    Route::get('/certs/{domain}/metadata', [CertificateApiController::class, 'metadata'])
        ->where('domain', '[A-Za-z0-9.\-]+')
        ->name('api.v1.certs.metadata');

    Route::get('/certs/{domain}/bundle', [CertificateApiController::class, 'bundle'])
        ->where('domain', '[A-Za-z0-9.\-]+')
        ->name('api.v1.certs.bundle');
});
