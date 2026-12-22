<?php

namespace App\Providers;

use App\Models\DamageReport;
use App\Models\User;
use App\Observers\DamageReportObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DamageReport::observe(DamageReportObserver::class);

        Gate::define('view-reporter-identity', function (User $user, DamageReport $report) {
            return $user->id === $report->user_id                               // the reporter themself
                || in_array(data_get($user, 'role'), ['officer', 'admin'], true); // BPK/BKSDA staff
        });

        // Moderasi laporan: hanya akun aktif dengan role moderator atau admin (bukan daftar email).
        Gate::define('moderate-reports', fn (User $user): bool => $user->is_active !== false
            && $user->hasRole(['moderator', 'admin']));

        // Dasbor instansi (PBI-26/27): petugas instansi aktif; admin dapat melihat semua wilayah.
        Gate::define('handle-agency-reports', fn (User $user): bool => $user->is_active !== false
            && $user->hasRole(['instansi', 'admin']));
    }
}
