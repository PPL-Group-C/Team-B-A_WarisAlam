<?php

namespace App\Http\Controllers;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\DamageReport;
use App\Models\User;
use App\Services\ReportStatusService;
use App\Support\ReportPresenter;
use App\Support\ReportPriority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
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

    public function index(Request $request, ReportStatusService $statuses): View
    {
        $user = $request->user();
        $provinces = $this->provincesOf($user);

        $filters = array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'province' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(DamageCategory::class)],
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'report' => ['nullable', 'integer'],
        ], [
            'status.in' => 'Status yang dipilih tidak tersedia.',
            'category.enum' => 'Kategori yang dipilih tidak tersedia.',
            'severity.between' => 'Tingkat kerusakan harus Level 1 sampai Level 5.',
            'sort.in' => 'Urutan yang dipilih tidak tersedia.',
        ]), fn ($v) => $v !== null && $v !== '') + ['status' => 'active', 'sort' => 'priority'];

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
    public function updateStatus(Request $request, DamageReport $report, ReportStatusService $statuses): RedirectResponse
    {
        Gate::authorize('handle-agency-reports');

        $provinces = $this->provincesOf($request->user());
        $report = $this->regionQuery($provinces)->findOrFail($report->id);

        $isResolving = $request->input('status') === ReportStatus::Resolved->value;

        $data = $request->validate([
            'status' => ['required', Rule::in([ReportStatus::InProgress->value, ReportStatus::Resolved->value])],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
            'evidence_photos' => [
                $isResolving ? 'required' : 'nullable',
                'array',
                ...($isResolving ? ['min:1'] : []),
                'max:5',
            ],
            'evidence_photos.*' => ['image', 'mimes:jpg,jpeg,png', 'max:10240'],
        ], [
            'status.required' => 'Status tindak lanjut wajib dipilih.',
            'status.in' => 'Status tindak lanjut harus Dalam Penanganan atau Selesai.',
            'note.required' => 'Catatan tindak lanjut wajib diisi.',
            'note.min' => 'Catatan tindak lanjut minimal :min karakter.',
            'note.max' => 'Catatan tindak lanjut maksimal :max karakter.',
            'evidence_photos.required' => 'Unggah minimal 1 foto bukti penyelesaian.',
            'evidence_photos.min' => 'Unggah minimal 1 foto bukti penyelesaian.',
            'evidence_photos.max' => 'Maksimal 5 foto bukti.',
            'evidence_photos.*.image' => 'Berkas bukti harus berupa foto.',
            'evidence_photos.*.mimes' => 'Format foto bukti harus JPG atau PNG.',
            'evidence_photos.*.max' => 'Ukuran tiap foto bukti maksimal 10 MB.',
        ]);

        $target = ReportStatus::from($data['status']);
        $redirectParams = $this->queueQuery($request) + ['report' => $report->id];

        if (! $statuses->canTransition($report, $target)) {
            return redirect()->route('agency.index', $redirectParams)
                ->with('error', InvalidStatusTransitionException::between($report->status, $target)->getMessage());
        }

        $storedPaths = [];

        try {
            $uploads = [];
            foreach ($request->file('evidence_photos', []) as $file) {
                $path = $file->store("reports/{$report->id}/progress", 'public');
                $storedPaths[] = $path;
                $uploads[] = [
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'size_kb' => (int) ceil($file->getSize() / 1024),
                ];
            }

            DB::transaction(function () use ($statuses, $report, $target, $request, $data, $uploads) {
                $statuses->transition($report, $target, $request->user(), $data['note']);

                if ($uploads !== []) {
                    $history = $report->statusHistories()
                        ->where('to_status', $target->value)
                        ->where('changed_by', $request->user()->getKey())
                        ->firstOrFail();

                    $history->photos()->createMany($uploads);
                }
            });
        } catch (InvalidStatusTransitionException $e) {
            Storage::disk('public')->delete($storedPaths);

            return redirect()->route('agency.index', $redirectParams)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Storage::disk('public')->delete($storedPaths);

            throw $e;
        }

        $code = ReportPresenter::code($report->id);
        $message = $target === ReportStatus::Resolved
            ? "Laporan {$code} diperbarui menjadi Selesai."
            : "Laporan {$code} diperbarui menjadi Dalam Penanganan.";

        return redirect()->route('agency.index', $redirectParams)->with('success', $message);
    }

    /**
     * Provinsi tugas petugas. null = semua wilayah (admin).
     *
     * @return list<string>|null
     */
    private function provincesOf(User $user): ?array
    {
        if ($user->hasRole('admin')) {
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
