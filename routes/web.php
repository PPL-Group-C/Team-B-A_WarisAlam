<?php

use App\Http\Controllers\DamageReportController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportVerificationController;
use App\Http\Controllers\ReputationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

if (app()->environment('local')) {
    Route::get('/dev-login', function () {
        $user = \App\Models\User::firstOrCreate(
            ['email' => 'dev@warisalam.test'],
            ['name' => 'Dev Reporter', 'password' => bcrypt('password')]
        );

        auth()->login($user);

        return redirect()->route('reports.create');
    });
}

Route::get('/', function () {
    return view('welcome');
});

// Public pages (identity masking happens in the views/resource).
Route::get('/laporan', [DamageReportController::class, 'index'])->name('reports.index');
Route::get('/laporan/{report}', [DamageReportController::class, 'show'])
    ->whereNumber('report')->name('reports.show');

Route::middleware('auth')->group(function () {
    // Filament's own logout answers 403 to a deactivated account; this one always works.
    Route::post('/keluar', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    })->name('logout');
});

Route::middleware(['auth', 'can:use-citizen-features'])->group(function () {
    Route::get('/laporan/baru', [DamageReportController::class, 'create'])->name('reports.create');
    Route::post('/laporan', [DamageReportController::class, 'store'])->name('reports.store');
    Route::get('/laporan/saya', [DamageReportController::class, 'mine'])->name('reports.mine');

    Route::post('/laporan/{report}/verifikasi', [ReportVerificationController::class, 'store'])
        ->whereNumber('report')->name('reports.verify');
    Route::delete('/laporan/{report}/verifikasi', [ReportVerificationController::class, 'destroy'])
        ->whereNumber('report')->name('reports.unverify');

    Route::get('/poin', [ReputationController::class, 'index'])->name('reputation.index');
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
});

Route::view('/map', 'map.index')->name('map.index');
Route::get('/map/sites', [MapController::class, 'sites'])->name('map.sites');

// Unknown addresses go through the "web" middleware too, so the 404 page still knows who is logged in.
Route::fallback(fn () => abort(404));
