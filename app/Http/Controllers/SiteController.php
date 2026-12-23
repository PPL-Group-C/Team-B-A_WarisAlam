<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use App\Models\SitePhoto;
use App\Models\User;
use App\Services\SiteGuardianService;
use App\Support\SignIn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman publik detail situs (Raihan, FR-11):
 * - PBI-13: sejarah, fakta, galeri foto
 * - PBI-14: status kondisi, skor ancaman, jumlah pengadopsi
 * - PBI-15: riwayat laporan terverifikasi + tautan kasus publik
 * - PBI-37..39 (Sprint 2): kartu adopsi, check-in GPS dan Site Guardian
 */
class SiteController extends Controller
{
    private const REPORTS_PER_PAGE = 5;

    public function show(Request $request, HeritageSite $site, SiteGuardianService $guardian): View
    {
        $reports = $this->publicReports($site)
            ->with(['photos', 'user:id,name'])
            ->latest('submitted_at')
            ->latest('id')
            ->paginate(self::REPORTS_PER_PAGE)
            ->fragment('riwayat-laporan');

        return view('sites.show', [
            'site' => $site,
            'type' => SiteType::tryFrom((string) $site->type) ?? SiteType::Cultural,
            'status' => $this->status($site),
            'score' => (float) $site->threat_score,
            'facts' => $this->facts($site),
            'photos' => SitePhoto::where('heritage_site_id', $site->id)->ordered()->get(),
            'adoptersCount' => SiteAdoption::where('heritage_site_id', $site->id)->count(),
            'reportStats' => $this->reportStats($site),
            'reports' => $reports,
            'adoption' => $this->adoptionPanel($site, $request->user(), $guardian),
        ]);
    }

    /** PBI-15: rekam jejak penanganan satu laporan terverifikasi. */
    public function report(HeritageSite $site, DamageReport $report): View
    {
        abort_unless($this->publicReports($site)->whereKey($report->getKey())->exists(), 404);

        $report->load([
            'photos',
            'user:id,name',
            'statusHistories' => fn ($query) => $query->reorder()->oldest('created_at')->oldest('id'),
        ]);

        return view('sites.report', [
            'site' => $site,
            'report' => $report,
            'status' => $this->status($site),
        ]);
    }

    /**
     * Laporan yang boleh tampil ke publik: sudah lolos moderasi
     * (verified → resolved) dan bukan duplikat (FR-11, FR-17).
     */
    private function publicReports(HeritageSite $site): Builder
    {
        return DamageReport::query()
            ->where('heritage_site_id', $site->getKey())
            ->whereIn('status', ReportStatus::values(ReportStatus::accepted()))
            ->notDuplicate();
    }

    /**
     * PBI-37..39: data kartu "Adopsi & Check-in" di sidebar detail situs.
     *
     * @return array<string, mixed>
     */
    private function adoptionPanel(HeritageSite $site, ?User $user, SiteGuardianService $guardian): array
    {
        $checkIns = $user
            ? SiteCheckIn::where('heritage_site_id', $site->id)->where('user_id', $user->id)
            : null;

        return [
            'user' => $user,
            'adopted' => $user
                ? SiteAdoption::where('heritage_site_id', $site->id)->where('user_id', $user->id)->first()
                : null,
            'radius' => $site->checkinRadius(),
            'checkInCount' => $checkIns ? (clone $checkIns)->count() : 0,
            'lastCheckIn' => $checkIns ? (clone $checkIns)->latest()->latest('id')->first() : null,
            'checkedInToday' => $checkIns ? (clone $checkIns)->today()->exists() : false,
            'progress' => $user ? $guardian->progress($user, $site) : null,
            'guardians' => SiteBadge::with('user:id,name')
                ->where('heritage_site_id', $site->id)
                ->where('type', SiteBadge::GUARDIAN)
                ->oldest('awarded_at')
                ->oldest('id')
                ->get(),
            'signInUrl' => SignIn::url(),
        ];
    }

    private function status(HeritageSite $site): SiteStatus
    {
        return SiteStatus::tryFrom((string) $site->status)
            ?? SiteStatus::fromScore((float) $site->threat_score);
    }

    /** @return list<array{label: string, value: string}> */
    private function facts(HeritageSite $site): array
    {
        $facts = is_array($site->facts) ? $site->facts : json_decode((string) $site->facts, true);

        return collect(is_array($facts) ? $facts : [])
            ->filter(fn ($fact) => is_array($fact) && filled($fact['label'] ?? null) && filled($fact['value'] ?? null))
            ->map(fn (array $fact) => ['label' => (string) $fact['label'], 'value' => (string) $fact['value']])
            ->values()
            ->all();
    }

    /** @return array{total: int, handling: int, resolved: int} */
    private function reportStats(HeritageSite $site): array
    {
        $counts = $this->publicReports($site)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $resolved = $counts->get(ReportStatus::Resolved->value, 0);

        return [
            'total' => $counts->sum(),
            'handling' => $counts->sum() - $resolved,
            'resolved' => $resolved,
        ];
    }
}
