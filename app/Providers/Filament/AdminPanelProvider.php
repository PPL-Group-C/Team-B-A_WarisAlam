<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Register;
use App\Http\Controllers\RegionalStatisticsController;
use App\Http\Controllers\ReportChartController;
use App\Http\Controllers\TopThreatenedSiteController;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->brandName('WarisAlam')
            ->path('admin')
            ->homeUrl('/') // the logo leads back to the public site
            ->login()
            ->registration(Register::class)
            ->passwordReset()
            ->profile(EditProfile::class)
            ->emailVerification()
            ->emailChangeVerification() // the old address stays until the new one is confirmed
            ->darkMode(false)
            ->colors([
                'primary' => Color::Green,
                'success' => Color::Emerald,
            ])
            ->discoverResources(
                in: app_path('Filament/Resources'),
                for: 'App\\Filament\\Resources'
            )
            ->navigationItems([
                NavigationItem::make('Jelajahi Peta')->icon(Heroicon::OutlinedMap)->url('/map')->sort(1),
                NavigationItem::make('Moderasi')->icon(Heroicon::OutlinedClipboardDocumentCheck)->url('/moderasi')->sort(2)
                    ->visible(fn (): bool => auth()->user()->can('moderate-reports')), // agency officers see the panel too
                NavigationItem::make('Petugas BPK/BKSDA')->icon(Heroicon::OutlinedBuildingLibrary)->url('/instansi')->sort(3),
            ])
            ->discoverPages(
                in: app_path('Filament/Pages'),
                for: 'App\\Filament\\Pages'
            )
            ->discoverWidgets(
                in: app_path('Filament/Widgets'),
                for: 'App\\Filament\\Widgets'
            )
            ->authenticatedRoutes(function (): void {
                Route::middleware('can:view-report-statistics')->group(function (): void {
                    Route::get('/report-charts/data', [ReportChartController::class, 'index'])->name('report-charts.data');
                    Route::get('/regional-statistics/data', [RegionalStatisticsController::class, 'index'])->name('regional-statistics.data');
                    Route::get('/top-threatened-sites/data', [TopThreatenedSiteController::class, 'index'])->name('top-threatened-sites.data');
                });
            })
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
