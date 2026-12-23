<?php

namespace App\Http\Controllers;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Http\Requests\StoreDamageReportRequest;
use App\Http\Resources\DamageReportResource;
use App\Models\DamageReport;
use App\Models\HeritageSite;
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
        return view('reports.create', [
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
                'old' => old(), // restores the form after a validation error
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
        return view('reports.show', [
            'report' => $report,
            'isOpen' => $isOpen,
            'myVote' => $request->user()
                ? $report->verifications()->where('user_id', $request->user()->id)->first()
                : null,
            'comments' => $report->verifications()->whereNotNull('comment')->latest()->limit(10)->get(),
        ]); //Todo: Refactor
    }

    public function store(StoreDamageReportRequest $request)
    {
        $isDraft = $request->isDraft();

        DB::transaction(function () use ($request, $isDraft) {
            $report = DamageReport::create([
                ...$request->safe()->only([
                    'heritage_site_id', 'latitude', 'longitude', 'gps_accuracy_m',
                    'location_source', 'category', 'severity', 'description',
                ]),
                'user_id' => $request->user()->id,
                'is_anonymous' => $request->boolean('is_anonymous'),
                'status' => $isDraft ? 'draft' : ReportStatus::Pending->value, // enters the moderation queue
                'declaration_accepted_at' => $isDraft ? null : now(),
                'submitted_at' => $isDraft ? null : now(),
            ]);

            foreach ($request->file('photos', []) as $file) {
                $sizeKb = (int) ceil($file->getSize() / 1024);
                $exif = ExifReader::read($file);

                $valid = $exif['lat'] !== null && $report->latitude !== null
                    && ExifReader::distanceMeters(
                        $exif['lat'], $exif['lng'],
                        (float) $report->latitude, (float) $report->longitude,
                    ) <= self::EXIF_MAX_DISTANCE_M;

                // The checks above needed the hidden GPS data; the public file must not reveal it.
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
                    'exif_valid' => $valid,
                    'exif_latitude' => $exif['lat'],
                    'exif_longitude' => $exif['lng'],
                    'taken_at' => $exif['taken_at'],
                ]);
            }
        });

        return redirect()
            ->route('reports.create')
            ->with('status', $isDraft
                ? 'Draf laporan tersimpan.'
                : 'Laporan terkirim dan menunggu verifikasi moderator.');
    }
}
