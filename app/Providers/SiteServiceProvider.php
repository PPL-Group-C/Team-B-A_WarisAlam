<?php

namespace App\Providers;

use App\Models\DamageReport;
use App\Observers\SiteGuardianReportObserver;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Fitur Detail Situs, Adopsi, Check-in & Badge (Raihan). Route dan observer
 * didaftarkan di sini, bukan di routes/web.php, bootstrap/app.php atau
 * AppServiceProvider, karena file-file itu juga diubah anggota lain dan
 * rawan konflik saat merge.
 */
class SiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(function () {
            $this->loadRoutesFrom(base_path('routes/sites.php'));
        });

        // PBI-39: laporan yang lolos moderasi ikut dihitung untuk badge Site Guardian.
        DamageReport::observe(SiteGuardianReportObserver::class);
    }
}
