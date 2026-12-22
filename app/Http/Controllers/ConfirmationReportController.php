<?php

namespace App\Http\Controllers;

use App\Enums\ConfirmationType;
use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\ReportVerification;
use App\Support\ReportPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * PBI-30 Laporan Konfirmasi: rekap jumlah konfirmasi & bantahan warga per laporan.
 * Akses dibatasi Gate "moderate-reports" (lihat routes/moderation.php).
 */
class ConfirmationReportController extends Controller
{
    public const RESPONSES = [
        'all' => 'Semua laporan',
        'voted' => 'Sudah ada tanggapan',
        'disputed' => 'Bantahan lebih banyak',
        'none' => 'Belum ada tanggapan',
    ];

    public const SORTS = [
        'confirmations' => 'Konfirmasi terbanyak',
        'disputes' => 'Bantahan terbanyak',
        'total' => 'Tanggapan terbanyak',
        'newest' => 'Laporan terbaru',
    ];

    public function index(Request $request): View
    {
        $filters = array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...ReportStatus::values(), 'all'])],
            'response' => ['nullable', Rule::in(array_keys(self::RESPONSES))],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
        ]), fn ($v) => $v !== null && $v !== '') + ['status' => 'all', 'response' => 'all', 'sort' => 'confirmations'];

        return view('moderation.confirmations', [
            'filters' => $filters,
            'reports' => $this->query($filters)
                ->paginate(config('moderation.queue_per_page', 15))
                ->withQueryString(),
            'stats' => $this->stats(),
            'statusOptions' => ReportStatus::cases(),
            'responses' => self::RESPONSES,
            'sorts' => self::SORTS,
        ]);
    }

    private function query(array $filters): Builder
    {
        return DamageReport::query()
            ->with('site:id,name')
            ->withConfirmationCounts()
            ->withCount('verifications')
            // Draf warga tidak termasuk alur moderasi.
            ->whereIn('status', ReportStatus::values())
            ->when($filters['status'] !== 'all', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['response'] === 'voted', fn (Builder $q) => $q->has('verifications'))
            ->when($filters['response'] === 'none', fn (Builder $q) => $q->doesntHave('verifications'))
            ->when($filters['response'] === 'disputed', fn (Builder $q) => $this->onlyDisputed($q))
            ->when(filled($filters['q'] ?? null), function (Builder $q) use ($filters) {
                $term = trim($filters['q']);
                $id = ReportPresenter::parseCode($term);

                $q->where(function (Builder $w) use ($term, $id) {
                    $w->whereHas('site', fn (Builder $s) => $s->where('name', 'like', '%'.$term.'%'));

                    if ($id !== null) {
                        $w->orWhereKey($id);
                    }
                });
            })
            ->when($filters['sort'] === 'confirmations', fn (Builder $q) => $q->orderByDesc('confirm_count')->orderBy('dispute_count'))
            ->when($filters['sort'] === 'disputes', fn (Builder $q) => $q->orderByDesc('dispute_count')->orderBy('confirm_count'))
            ->when($filters['sort'] === 'total', fn (Builder $q) => $q->orderByDesc('verifications_count'))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');
    }

    /** Bantahan > konfirmasi, sama dengan peringatan di panel detail moderasi. */
    private function onlyDisputed(Builder $query): Builder
    {
        $count = '(SELECT COUNT(*) FROM report_verifications rv'
            .' WHERE rv.damage_report_id = damage_reports.id AND rv.verdict = ?)';

        return $query->whereRaw("{$count} > {$count}", [
            ConfirmationType::Dispute->value,
            ConfirmationType::Confirm->value,
        ]);
    }

    /** Ringkasan seluruh laporan, tidak ikut filter. */
    private function stats(): array
    {
        $moderated = DamageReport::query()->whereIn('status', ReportStatus::values());

        $votes = ReportVerification::query()
            ->whereIn('damage_report_id', (clone $moderated)->select('id'))
            ->selectRaw('verdict, COUNT(*) as total')
            ->groupBy('verdict')
            ->pluck('total', 'verdict');

        return [
            'voted' => (clone $moderated)->has('verifications')->count(),
            'confirms' => (int) ($votes[ConfirmationType::Confirm->value] ?? 0),
            'disputes' => (int) ($votes[ConfirmationType::Dispute->value] ?? 0),
            'disputed' => $this->onlyDisputed(clone $moderated)->count(),
        ];
    }
}
