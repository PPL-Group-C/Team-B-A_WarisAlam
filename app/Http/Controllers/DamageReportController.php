<?php

namespace App\Http\Controllers;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Http\Requests\StoreDamageReportRequest;
use App\Http\Resources\DamageReportResource;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\User;
use App\Support\ExifReader;
use App\Support\PhotoMetadata;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DamageReportController extends Controller
{
    /** A photo counts as "EXIF Valid" if its GPS is within this distance of the pin. */
    private const EXIF_MAX_DISTANCE_M = 200;

    private const SEVERITY_LEVELS = [
        ['value' => 1, 'name' => 'Ringan', 'title' => 'Kerusakan Kosmetik',
            'description' => 'Kerusakan minor pada permukaan tanpa dampak pada struktur atau nilai sejarah; cukup dipantau berkala.'],
        ['value' => 2, 'name' => 'Rendah', 'title' => 'Kerusakan Permukaan Terbatas',
            'description' => 'Kerusakan terbatas yang perlu dijadwalkan dalam pemeliharaan rutin oleh pengelola situs.'],
        ['value' => 3, 'name' => 'Sedang', 'title' => 'Kerusakan Material Parsial',
            'description' => 'Kerusakan material parsial namun belum meruntuhkan struktur utama cagar budaya; membutuhkan penanganan restorasi kimiawi/konservasi khusus oleh tim BPK dalam kurun waktu 48 jam ke depan.'],
        ['value' => 4, 'name' => 'Tinggi', 'title' => 'Kerusakan Struktural Luas',
            'description' => 'Kerusakan luas pada elemen penting yang berisiko memburuk dengan cepat; butuh penanganan prioritas tim BPK.'],
        ['value' => 5, 'name' => 'Kritis/Darurat', 'title' => 'Ancaman Langsung',
            'description' => 'Ancaman langsung terhadap keutuhan struktur atau situs; butuh respons darurat dan pengamanan area segera.'],
    ];

    public function create()
    {
        return $this->form();
    }

    /** Continue a saved draft in the same form. */
    public function edit(Request $request, DamageReport $report)
    {
        abort_unless($report->isDraftOf($request->user()), 404);

        return $this->form($report->load('photos'));
    }

    private function form(?DamageReport $draft = null)
    {
        // After a validation error the typed values win over the saved draft.
        $old = old() ?: ($draft ? [
            ...$draft->only(['heritage_site_id', 'latitude', 'longitude', 'gps_accuracy_m',
                'location_source', 'severity', 'description']),
            'category' => $draft->category?->value,
            'is_anonymous' => $draft->is_anonymous ? '1' : '0',
        ] : []);

        $removed = $old['remove_photos'] ?? [];

        return view('reports.create', [
            'draft' => $draft,
            'categories' => collect(DamageCategory::cases())->map(fn (DamageCategory $c) => [
                'value' => $c->value,
                'label' => $c->label(),
                'description' => $c->description(),
                'icon' => $c->icon(),
            ]),
            'initial' => [
                'sites' => HeritageSite::orderBy('name')
                    ->get(['id', 'name', 'registration_id', 'heritage_note', 'latitude', 'longitude']),
                'levels' => self::SEVERITY_LEVELS,
                'old' => $old,
                'savedPhotos' => ($draft?->photos ?? collect())->map(fn ($photo) => [
                    'id' => $photo->id,
                    'url' => asset('storage/'.$photo->path),
                    'name' => $photo->original_name,
                    'bytes' => $photo->size_kb * 1024,
                    'latitude' => $photo->exif_latitude,
                    'longitude' => $photo->exif_longitude,
                    'taken_at' => $photo->taken_at?->locale('id')->translatedFormat('j M Y, H.i'),
                    'removed' => in_array($photo->id, $removed),
                ])->values(),
            ],
        ]);
    }

    /** Community feed, newest first. */
    public function index(Request $request)
    {
        $reports = DamageReport::withVerificationCounts()
            ->with('site', 'user')
            ->openTo($request->user())
            ->latest('submitted_at')
            ->paginate(12);

        return view('reports.index', compact('reports'));
    }

    /** PBI-19: every report of the logged-in user, drafts and rejected ones included. */
    public function mine(Request $request)
    {
        $reports = DamageReport::with('site')
            ->whereBelongsTo($request->user())
            ->latest('id')
            ->paginate(12);

        return view('reports.mine', compact('reports'));
    }

    /** One report with its verification panel (HTML), or JSON when the client asks for it. */
    public function show(Request $request, DamageReport $report)
    {
        $user = $request->user();
        $isOpen = $report->isOpenTo($user);

        // The owner always sees their own report; moderators see everything except drafts.
        abort_unless($isOpen
            || $user?->id === $report->user_id
            || ($report->status !== 'draft' && $user?->can('moderate-reports')), 404);

        $report = DamageReport::withVerificationCounts()
            ->with('site', 'photos', 'user')
            ->findOrFail($report->id);

        if ($request->wantsJson()) {
            return new DamageReportResource($report);
        }

        // from here
        return view('reports.show', $this->detailData($report, $isOpen, $user));
    }

    /** Data for the detail page: the report, the viewer's own vote and the latest comments. */
    private function detailData(DamageReport $report, bool $isOpen, ?User $user): array
    {
        return [
            'report' => $report,
            'isOpen' => $isOpen,
            'myVote' => $user ? $report->verifications()->where('user_id', $user->id)->first() : null,
            'comments' => $report->verifications()->whereNotNull('comment')->latest()->limit(10)->get(),
        ];
    } // Todo: Refactor

    public function store(StoreDamageReportRequest $request)
    {
        $report = DB::transaction(function () use ($request) {
            $report = DamageReport::create([
                ...$this->attributes($request),
                'user_id' => $request->user()->id,
            ]);

            $this->addPhotos($report, $request);

            return $report;
        });

        return $this->saved($request, $report);
    }

    /** Save a draft again, or submit it. */
    public function update(StoreDamageReportRequest $request, DamageReport $report)
    {
        [$report, $removedPaths] = DB::transaction(function () use ($request, $report) {
            // Lock the row so a second click or tab cannot submit the same draft twice.
            $locked = DamageReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->isDraftOf($request->user()), 404);

            $locked->update($this->attributes($request));

            $removed = $locked->photos()->whereKey($request->validated('remove_photos', []))->get();
            $removed->each->delete();

            // The pin may have moved since the kept photos were uploaded.
            foreach ($locked->photos as $photo) {
                $photo->update(['exif_valid' => $this->matchesPin($locked, $photo->exif_latitude, $photo->exif_longitude)]);
            }

            $this->addPhotos($locked, $request);

            return [$locked, $removed->pluck('path')->all()];
        });

        // Only after the commit, so a failed save keeps its files.
        Storage::disk('public')->delete($removedPaths);

        return $this->saved($request, $report);
    }

    private function attributes(StoreDamageReportRequest $request): array
    {
        $isDraft = $request->isDraft();
        $fields = ['heritage_site_id', 'latitude', 'longitude', 'gps_accuracy_m',
            'location_source', 'category', 'severity', 'description'];

        return [
            ...array_combine($fields, array_map(fn ($field) => $request->validated($field), $fields)),
            'is_anonymous' => $request->boolean('is_anonymous'),
            'status' => $isDraft ? 'draft' : ReportStatus::Pending->value, // enters the moderation queue
            'declaration_accepted_at' => $isDraft ? null : now(),
            'submitted_at' => $isDraft ? null : now(),
        ];
    }

    private function addPhotos(DamageReport $report, StoreDamageReportRequest $request): void
    {
        foreach ($request->file('photos', []) as $file) {
            $sizeKb = (int) ceil($file->getSize() / 1024);
            $exif = ExifReader::read($file);

            // The checks need the hidden GPS data; the public file must not reveal it.
            try {
                $photo = PhotoMetadata::strip($file->getContent());
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['photos' => "Foto {$file->getClientOriginalName()} rusak. Pilih foto lain."]);
            }

            $path = "reports/{$report->id}/{$file->hashName()}";
            Storage::disk('public')->put($path, $photo);

            $report->photos()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'size_kb' => $sizeKb,
                'exif_valid' => $this->matchesPin($report, $exif['lat'], $exif['lng']),
                'exif_latitude' => $exif['lat'],
                'exif_longitude' => $exif['lng'],
                'taken_at' => $exif['taken_at'],
            ]);
        }
    }

    private function matchesPin(DamageReport $report, $lat, $lng): bool
    {
        return $lat !== null && $report->latitude !== null
            && ExifReader::distanceMeters(
                (float) $lat, (float) $lng,
                (float) $report->latitude, (float) $report->longitude,
            ) <= self::EXIF_MAX_DISTANCE_M;
    }

    private function saved(StoreDamageReportRequest $request, DamageReport $report)
    {
        // A draft stays open, so saving again updates it instead of creating a copy.
        return $request->isDraft()
            ? redirect()->route('reports.edit', $report)->with('status', 'Draf laporan tersimpan.')
            : redirect()->route('reports.create')->with('status', 'Laporan terkirim dan menunggu verifikasi moderator.');
    }
}
