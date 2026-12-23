<?php

/*
| Dasbor instansi (PBI-26/27, Akmal). Dimuat dengan middleware "web" dari
| bootstrap/app.php, sama seperti routes/moderation.php.
*/

use App\Http\Controllers\AgencyReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:handle-agency-reports')
    ->prefix('instansi')
    ->name('agency.')
    ->group(function () {
        Route::get('/', [AgencyReportController::class, 'index'])->name('index');
        Route::post('/{report}/status', [AgencyReportController::class, 'updateStatus'])
            ->whereNumber('report')
            ->name('status.update');
    });
