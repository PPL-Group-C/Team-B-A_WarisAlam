<?php

namespace App\Providers;

use App\Models\DamageReport;
use App\Models\User;
use App\Observers\DamageReportObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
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

        // After login, do not send a non-admin back to an admin page they opened as a guest: it would answer 403.
        Event::listen(function (Login $event) {
            if (! $event->user->isAdmin() && str_starts_with((string) session('url.intended'), url('/admin'))) {
                session()->forget('url.intended');
            }
        });

        Gate::define('view-reporter-identity', function (User $user, DamageReport $report) {
            if ($user->id === $report->user_id) {
                return true;
            }

            if ($user->is_active === false) {
                return false;
            }

            // BPK/BKSDA officers: only reports forwarded to their own provinces, like their dashboard.
            return $user->isAdmin() || ($user->hasRole('instansi')
                && in_array($report->status, ['forwarded', 'in_progress', 'resolved'], true)
                && $user->provinces()->where('province', $report->forwarded_province)->exists());
        });

        // Reporting, voting and points: a deactivated account may still have an open session.
        Gate::define('use-citizen-features', fn (User $user): bool => $user->is_active !== false);

        // Moderasi laporan: hanya akun aktif dengan role moderator atau admin (bukan daftar email).
        Gate::define('moderate-reports', fn (User $user): bool => $user->is_active !== false
            && $user->hasRole(['moderator', 'admin', 'superadmin']));

        // Dasbor instansi (PBI-26/27): petugas instansi aktif; admin dapat melihat semua wilayah.
        Gate::define('handle-agency-reports', fn (User $user): bool => $user->is_active !== false
            && $user->hasRole(['instansi', 'admin', 'superadmin']));

        // Statistik laporan (PBI-40..42): admin melihat semua wilayah, instansi hanya provinsinya.
        Gate::define('view-report-statistics', fn (User $user): bool => $user->is_active !== false
            && $user->hasRole(['instansi', 'admin', 'superadmin']));
    }
}
