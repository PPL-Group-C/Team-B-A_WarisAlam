<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // F08 Moderasi Laporan.
            Route::middleware('web')->group(base_path('routes/moderation.php'));

            // Dasbor instansi: laporan yang diteruskan ke wilayah petugas (PBI-26/27).
            Route::middleware('web')->group(base_path('routes/agency.php'));

            // Route bantu pengembangan lokal (opsional, tidak di-commit).
            if (app()->environment('local') && file_exists($dev = base_path('routes/dev.php'))) {
                Route::middleware('web')->group($dev);
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The only login page is the Filament one; it sends users back to the page they wanted.
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
