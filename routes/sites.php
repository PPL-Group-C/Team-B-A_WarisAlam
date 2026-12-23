<?php

use App\Http\Controllers\SiteAdoptionController;
use App\Http\Controllers\SiteCheckInController;
use App\Http\Controllers\SiteController;
use App\Http\Middleware\RequireSignIn;
use Illuminate\Support\Facades\Route;

Route::get('/sites/{site}', [SiteController::class, 'show'])
    ->whereNumber('site')
    ->name('sites.show');

Route::get('/sites/{site}/laporan/{report}', [SiteController::class, 'report'])
    ->whereNumber(['site', 'report'])
    ->name('sites.reports.show');

// Adopsi, check-in & badge (Sprint 2, PBI-37..39): hanya untuk akun yang masuk.
Route::middleware(RequireSignIn::class)->group(function () {
    Route::get('/adopsi-saya', [SiteAdoptionController::class, 'index'])
        ->name('adoptions.index');

    Route::post('/sites/{site}/adopsi', [SiteAdoptionController::class, 'store'])
        ->whereNumber('site')
        ->name('sites.adopt');

    Route::delete('/sites/{site}/adopsi', [SiteAdoptionController::class, 'destroy'])
        ->whereNumber('site')
        ->name('sites.unadopt');

    Route::post('/sites/{site}/check-in', [SiteCheckInController::class, 'store'])
        ->whereNumber('site')
        ->middleware('throttle:10,1')
        ->name('sites.check-in');
});
