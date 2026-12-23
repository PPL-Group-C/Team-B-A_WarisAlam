<?php

namespace App\Http\Controllers;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Http\Requests\AgencyReportFilterRequest;
use App\Http\Requests\UpdateReportStatusRequest;
use App\Models\DamageReport;
use App\Models\User;
use App\Services\ReportStatusService;
use App\Support\ReportPresenter;
use App\Support\ReportPriority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

/**
 * PBI-26: dasbor petugas instansi. Petugas hanya melihat laporan yang diteruskan
 * ke provinsi tugasnya (user_provinces); admin melihat semua wilayah.
 * Akses dibatasi Gate "handle-agency-reports" (lihat routes/agency.php).
 */
class AgencyReportController extends Controller
{
    /** Parameter filter dasbor yang dipertahankan setelah aksi. */
    private const QUEUE_PARAMS = ['q', 'status', 'province', 'category', 'severity', 'sort'];

    /** Urutan bawaan: prioritas otomatis, sama dengan antrean moderasi. */
    public const SORTS = [
        'priority' => 'Prioritas tertinggi (otomatis)',
        'newest' => 'Terbaru diteruskan',
        'severity' => 'Tingkat kerusakan tertinggi',
    ];

    /** Filter status: "active" = belum selesai (Diteruskan + Dalam Penanganan). */
    public const STATUSES = [
        'active' => 'Perlu tindak lanjut',
        'forwarded' => 'Diteruskan',
        'in_progress' => 'Dalam Penanganan',
        'resolved' => 'Selesai',
        'all' => 'Semua status',
    ];

    public function index(AgencyReportFilterRequest $request, ReportStatusService $statuses): View
    {
        $user = $request->user();
        $provinces = $this->provincesOf($user);
        $filters = $request->filters();

        $reports = $this->listQuery($provinces, $filters)
            ->paginate(config('moderation.queue_per_page', 15))
            ->withQueryString();

        $selectedId = $request->integer('report') ?: $reports->first()?->id;
        $selected = $selectedId ? $this->selectedReport($provinces, $selectedId) : null;
        abort_if($request->filled('report') && ! $selected, 404);

        return view('agency.index', [
            'filters' => $filters,
            'reports' => $reports,
            'selected' => $selected,
            'allowedTransitions' => $selected ? $statuses->allowedTransitions($selected) : [],
            'returnQuery' => http_build_query(array_intersect_key($filters, array_flip(self::QUEUE_PARAMS))),
            'provinces' => $provinces,
            'stats' => $this->stats($provinces),
            'categories' => DamageCategory::cases(),
            'statuses' => self::STATUSES,
            'sorts' => self::SORTS,
            'viewer' => $user,
        ]);
    }

    /**
     * PBI-27: perbarui status laporan ke Dalam Penanganan atau Selesai
     * dengan catatan dan bukti foto lapangan.
     */
    public function updateStatus(UpdateReportStatusRequest $request, DamageReport $report, ReportStatusService $statuses): RedirectResponse
    {
        $provinces = $this->provincesOf($request->user());
        $report = $this->regionQuery($provinces)->findOrFail($report->id);

        $target = $request->targetStatus();
        $redirectParams = $this->queueQuery($request) + ['report' => $report->id];

        if (! $statuses->canTransition($report, $target)) {
            return redirect()->route('agency.index', $redirectParams)
                ->with('error', InvalidStatusTransitionException::between($report->status, $target)->getMessage());
        }

        $uploads = $this->storeEvidence($report, $request->evidencePhotos());

        try {
            DB::transaction(function () use ($statuses, $report, $target, $request, $uploads) {
                $history = $statuses->transitionWithHistory($report, $target, $request->user(), $request->note());

                if ($uploads !== []) {
                    $history->photos()->createMany($uploads);
                }
            });
        } catch (InvalidStatusTransitionException $e) {
            Storage::disk('public')->delete(array_column($uploads, 'path'));

            return redirect()->route('agency.index', $redirectParams)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Storage::disk('public')->delete(array_column($uploads, 'path'));

            throw $e;
        }

        $code = ReportPresenter::code($report->id);
        $message = $target === ReportStatus::Resolved
            ? "Laporan {$code} diperbarui menjadi Selesai."
            : "Laporan {$code} diperbarui menjadi Dalam Penanganan.";

        return redirect()->route('agency.index', $redirectParams)->with('success', $message);
    }

    /**
     * Simpan foto bukti ke disk publik.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, original_name: string, size_kb: int}>
     */
    private function storeEvidence(DamageReport $report, array $files): array
    {
        return array_map(fn (UploadedFile $file) => [
            'path' => $file->store("reports/{$report->id}/progress", 'public'),
            'original_name' => $file->getClientOriginalName(),
            'size_kb' => (int) ceil($file->getSize() / 1024),
        ], $files);
    }

    /**
     * Provinsi tugas petugas. null = semua wilayah (admin).
     *
     * @return list<string>|null
     */
    private function provincesOf(User $user): ?array
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $user->provinces()->orderBy('province')->pluck('province')
            ->map(fn ($p) => trim($p))->filter()->unique()->values()->all();
    }

    /** Laporan yang sudah diteruskan ke wilayah petugas. */
    private function regionQuery(?array $provinces): Builder
    {
        $statuses = [ReportStatus::Forwarded->value, ReportStatus::InProgress->value, ReportStatus::Resolved->value];

        return DamageReport::query()
            ->whereIn('damage_reports.status', $statuses)
            ->whereNotNull('damage_reports.forwarded_province')
            ->when($provinces !== null, fn (Builder $q) => $this->whereProvinceIn($q, $provinces));
    }

    private function whereProvinceIn(Builder $query, array $provinces): Builder
    {
        if ($provinces === []) {
            return $query->whereRaw('1 = 0');
        }

        $lower = array_map(fn ($p) => mb_strtolower(trim($p)), $provinces);

        return $query->whereRaw(
            'LOWER(damage_reports.forwarded_province) IN ('.implode(',', array_fill(0, count($lower), '?')).')',
            $lower,
        );
    }

    private function listQuery(?array $provinces, array $filters): Builder
    {
        $query = $this->regionQuery($provinces)->select('damage_reports.*');
        ReportPriority::select($query);

        $status = $filters['status'];

        return $query
            ->with(['site:id,name,city,province', 'photos:id,damage_report_id,path,original_name'])
            ->withConfirmationCounts()
            ->when($status === 'active', fn (Builder $q) => $q->whereIn('damage_reports.status', [ReportStatus::Forwarded->value, ReportStatus::InProgress->value]))
            ->when(! in_array($status, ['active', 'all'], true), fn (Builder $q) => $q->where('damage_reports.status', $status))
            ->when($filters['province'] ?? null, fn (Builder $q, $province) => $this->whereProvinceIn($q, [$province]))
            ->when($filters['category'] ?? null, fn (Builder $q, $category) => $q->where('category', $category))
            ->when($filters['severity'] ?? null, fn (Builder $q, $severity) => $q->where('severity', $severity))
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
            ->when($filters['sort'] === 'priority', fn (Builder $q) => ReportPriority::orderByScore($q))
            ->when($filters['sort'] === 'newest', fn (Builder $q) => $q->orderByDesc('forwarded_at'))
            ->when($filters['sort'] === 'severity', fn (Builder $q) => $q->orderByDesc('severity'))
            ->orderBy('forwarded_at')
            ->orderBy('damage_reports.id');
    }

    private function selectedReport(?array $provinces, int $id): ?DamageReport
    {
        return $this->regionQuery($provinces)
            ->with([
                'site',
                'user:id,name',
                'photos',
                'moderator:id,name',
                'statusHistories.changedBy:id,name',
                'statusHistories.photos',
            ])
            ->withConfirmationCounts()
            ->find($id);
    }

    /** Kartu statistik wilayah. */
    private function stats(?array $provinces): array
    {
        $counts = $this->regionQuery($provinces)
            ->selectRaw('damage_reports.status, COUNT(*) as total')
            ->groupBy('damage_reports.status')
            ->pluck('total', 'status');

        $active = $this->regionQuery($provinces)
            ->whereIn('damage_reports.status', [ReportStatus::Forwarded->value, ReportStatus::InProgress->value])
            ->select('damage_reports.id');
        ReportPriority::select($active);

        return [
            'forwarded' => (int) ($counts[ReportStatus::Forwarded->value] ?? 0),
            'in_progress' => (int) ($counts[ReportStatus::InProgress->value] ?? 0),
            'resolved' => (int) ($counts[ReportStatus::Resolved->value] ?? 0),
            'high_priority' => $active->get()
                ->filter(fn ($r) => ReportPriority::level((int) $r->priority_score) === ReportPriority::HIGH)
                ->count(),
        ];
    }

    private function queueQuery(Request $request): array
    {
        parse_str((string) $request->input('return_query', ''), $query);

        return array_filter(
            array_intersect_key($query, array_flip(self::QUEUE_PARAMS)),
            fn ($v) => is_string($v) && $v !== '',
        );
    }
}
