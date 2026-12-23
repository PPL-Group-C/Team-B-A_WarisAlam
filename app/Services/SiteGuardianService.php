<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * PBI-39: badge Site Guardian untuk warga yang aktif menjaga satu situs,
 * yaitu setelah cukup check-in ATAU cukup laporan terverifikasi di situs itu.
 */
class SiteGuardianService
{
    /**
     * @return array{checkins: int, reports: int, min_checkins: int, min_reports: int, earned: bool}
     */
    public function progress(User $user, HeritageSite $site): array
    {
        return [
            'checkins' => $this->checkInCount($user, $site),
            'reports' => $this->verifiedReportCount($user, $site),
            'min_checkins' => $this->minCheckIns(),
            'min_reports' => $this->minReports(),
            'earned' => $this->badge($user, $site) !== null,
        ];
    }

    public function badge(User $user, HeritageSite $site): ?SiteBadge
    {
        return SiteBadge::where([
            'user_id' => $user->id,
            'heritage_site_id' => $site->id,
            'type' => SiteBadge::GUARDIAN,
        ])->first();
    }

    /**
     * Berikan badge bila syarat terpenuhi. Mengembalikan badge yang BARU
     * diberikan, atau null bila belum memenuhi syarat atau sudah punya.
     */
    public function evaluate(User $user, HeritageSite $site): ?SiteBadge
    {
        if ($this->badge($user, $site)) {
            return null;
        }

        $reason = match (true) {
            $this->checkInCount($user, $site) >= $this->minCheckIns() => SiteBadge::REASON_CHECKINS,
            $this->verifiedReportCount($user, $site) >= $this->minReports() => SiteBadge::REASON_REPORTS,
            default => null,
        };

        if ($reason === null) {
            return null;
        }

        $badge = SiteBadge::createOrFirst(
            ['user_id' => $user->id, 'heritage_site_id' => $site->id, 'type' => SiteBadge::GUARDIAN],
            ['reason' => $reason, 'awarded_at' => now()],
        );

        return $badge->wasRecentlyCreated ? $badge : null;
    }

    /** Periksa ulang semua pasangan warga–situs, mis. untuk data lama. */
    public function syncAll(): int
    {
        $pairs = SiteCheckIn::query()->select('user_id', 'heritage_site_id')
            ->union($this->countedReports()->select('user_id', 'heritage_site_id'))
            ->get();

        $users = User::whereIn('id', $pairs->pluck('user_id')->unique())->get()->keyBy('id');
        $sites = HeritageSite::whereIn('id', $pairs->pluck('heritage_site_id')->unique())->get()->keyBy('id');

        return $pairs
            ->filter(fn ($pair) => $users->has($pair->user_id) && $sites->has($pair->heritage_site_id))
            ->filter(fn ($pair) => $this->evaluate($users[$pair->user_id], $sites[$pair->heritage_site_id]) !== null)
            ->count();
    }

    public function checkInCount(User $user, HeritageSite $site): int
    {
        return SiteCheckIn::where('user_id', $user->id)
            ->where('heritage_site_id', $site->id)
            ->count();
    }

    public function verifiedReportCount(User $user, HeritageSite $site): int
    {
        return $this->countedReports()
            ->where('user_id', $user->id)
            ->where('heritage_site_id', $site->id)
            ->count();
    }

    /**
     * Laporan yang dihitung: lolos moderasi, bukan duplikat, dan tidak anonim.
     * Laporan anonim tidak dihitung karena nama Site Guardian tampil di
     * halaman publik dan bisa membuka identitas pelapor anonim.
     */
    private function countedReports(): Builder
    {
        return DamageReport::query()
            ->whereIn('status', ReportStatus::values(ReportStatus::accepted()))
            ->notDuplicate()
            ->where('is_anonymous', false)
            ->whereNotNull('user_id')
            ->whereNotNull('heritage_site_id');
    }

    private function minCheckIns(): int
    {
        return max(1, (int) config('adoption.guardian.min_checkins', 5));
    }

    private function minReports(): int
    {
        return max(1, (int) config('adoption.guardian.min_verified_reports', 3));
    }
}
