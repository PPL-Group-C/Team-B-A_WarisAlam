<?php

use App\Http\Controllers\DamageReportController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportVerificationController;
use App\Http\Controllers\ReputationController;
use App\Http\Controllers\TransparencyReportController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

if (app()->environment('local')) {
    Route::get('/dev-login', function () {
        $user = \App\Models\User::firstOrCreate(
            ['email' => 'dev@warisalam.test'],
            ['name' => 'Dev Reporter', 'password' => bcrypt('password')]
        );

        $user->markEmailAsVerified();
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
    // FR-01: only an account with a confirmed email address may report or vote.
    Route::middleware('verified:filament.admin.auth.email-verification.prompt')->group(function () {
        Route::get('/laporan/baru', [DamageReportController::class, 'create'])->name('reports.create');
        Route::post('/laporan', [DamageReportController::class, 'store'])
            ->middleware('throttle:20,60,laporan')->name('reports.store');
        Route::get('/laporan/{report}/edit', [DamageReportController::class, 'edit'])
            ->whereNumber('report')->name('reports.edit');
        Route::put('/laporan/{report}', [DamageReportController::class, 'update'])
            ->whereNumber('report')->middleware('throttle:20,60,laporan')->name('reports.update');
        Route::post('/laporan/{report}/verifikasi', [ReportVerificationController::class, 'store'])
            ->whereNumber('report')->name('reports.verify');
    });

    Route::get('/laporan/saya', [DamageReportController::class, 'mine'])->name('reports.mine');
    Route::delete('/laporan/{report}/verifikasi', [ReportVerificationController::class, 'destroy'])
        ->whereNumber('report')->name('reports.unverify');

    Route::get('/poin', [ReputationController::class, 'index'])->name('reputation.index');
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
});

// Donations (PBI-43) and the use of the money (PBI-44).
Route::middleware(['auth', 'can:use-citizen-features'])->group(function () {
    Route::get('/sites/{site}/donasi', [DonationController::class, 'create'])->whereNumber('site')->name('donations.create');
    Route::post('/sites/{site}/donasi', [DonationController::class, 'store'])->whereNumber('site')->middleware('throttle:10,1')->name('donations.store');
    Route::get('/donasi/{donation}', [DonationController::class, 'show'])->whereNumber('donation')->name('donations.show');
});
Route::middleware(['auth', 'can:handle-agency-reports'])->prefix('dana-donasi')->name('transparency.')->group(function () {
    Route::get('/', [TransparencyReportController::class, 'index'])->name('index');
    Route::get('/{site}', [TransparencyReportController::class, 'show'])->whereNumber('site')->name('show');
    Route::post('/{site}', [TransparencyReportController::class, 'store'])->whereNumber('site')->name('store');
});
Route::post('/midtrans/notifikasi', [DonationController::class, 'notification'])
    ->withoutMiddleware(PreventRequestForgery::class)->name('donations.notification');

Route::view('/map', 'map.index')->name('map.index');
Route::get('/map/sites', [MapController::class, 'sites'])->name('map.sites');

// Unknown addresses go through the "web" middleware too, so the 404 page still knows who is logged in.
Route::fallback(fn () => abort(404));
