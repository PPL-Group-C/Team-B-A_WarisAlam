<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Exceptions\InvalidDuplicateException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\DamageReport;
use App\Services\DuplicateReportService;
use App\Services\ReportForwardingService;
use App\Services\ReportStatusService;
use App\Support\ReportPresenter;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Moderasi (PBI-23/24/25): Setujui / Tolak / Konfirmasi Selesai / Tandai Duplikat / Teruskan ke Instansi.
 * Semua perubahan status lewat ReportStatusService.
 */
class ModerationActionController extends Controller
{
    /** Parameter antrean yang dipertahankan setelah aksi (tanpa "report"). */
    private const QUEUE_PARAMS = ['q', 'status', 'category', 'severity', 'sort'];

    public function __construct(
        private readonly ReportStatusService $statuses,
        private readonly ReportForwardingService $forwarding,
    ) {}

    public function approve(Request $request, DamageReport $report): RedirectResponse
    {
        Gate::authorize('moderate-reports');

        $data = $request->validate([
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'moderator_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'severity.integer' => 'Tingkat kerusakan harus dipilih dari Level 1 sampai Level 5.',
            'severity.between' => 'Tingkat kerusakan harus dipilih dari Level 1 sampai Level 5.',
            'moderator_note.max' => 'Catatan moderator maksimal :max karakter.',
        ]);

        $attributes = ['moderator_note' => $data['moderator_note'] ?? null];
        $notes = [$data['moderator_note'] ?? null];

        $newSeverity = isset($data['severity']) ? (int) $data['severity'] : null;
        if ($newSeverity !== null && $newSeverity !== (int) $report->severity) {
            $attributes['severity'] = $newSeverity;
            // Simpan nilai asli pelapor hanya pada penyesuaian pertama.
            $attributes['severity_original'] = $report->severity_original ?? $report->severity;
            array_unshift($notes, "Tingkat kerusakan diubah dari Level {$report->severity} menjadi Level {$newSeverity}.");
        }

        // Setelah disetujui, sistem langsung meneruskan laporan ke instansi (PBI-25, ForwardVerifiedReport).
        return $this->apply($request, $report, ReportStatus::Verified, $notes, $attributes,
            fn (DamageReport $r) => $this->approvedMessage($r));
    }

    public function reject(Request $request, DamageReport $report): RedirectResponse
    {
        Gate::authorize('moderate-reports');

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'moderator_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal :min karakter.',
            'rejection_reason.max' => 'Alasan penolakan maksimal :max karakter.',
            'moderator_note.max' => 'Catatan moderator maksimal :max karakter.',
        ]);

        return $this->apply($request, $report, ReportStatus::Rejected,
            [$data['rejection_reason']],
            [
                'rejection_reason' => trim($data['rejection_reason']),
                'moderator_note' => $data['moderator_note'] ?? null,
            ],
            'Laporan '.ReportPresenter::code($report->id).' ditolak. Alasan penolakan telah disimpan dan dapat dibaca oleh pelapor.');
    }

    public function resolve(Request $request, DamageReport $report): RedirectResponse
    {
        Gate::authorize('moderate-reports');

        $data = $request->validate([
            'resolution_note' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'resolution_note.required' => 'Catatan penyelesaian wajib diisi.',
            'resolution_note.min' => 'Catatan penyelesaian minimal :min karakter.',
            'resolution_note.max' => 'Catatan penyelesaian maksimal :max karakter.',
        ]);

        return $this->apply($request, $report, ReportStatus::Resolved, [$data['resolution_note']], [],
            'Penyelesaian laporan '.ReportPresenter::code($report->id).' telah dikonfirmasi.');
    }

    public function markDuplicate(Request $request, DamageReport $report, DuplicateReportService $duplicates): RedirectResponse
    {
        Gate::authorize('moderate-reports');

        $data = $request->validate([
            'duplicate_of_id' => ['required', 'integer', 'exists:damage_reports,id'],
            'duplicate_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'duplicate_of_id.required' => 'Pilih laporan induk terlebih dahulu.',
            'duplicate_of_id.integer' => 'Laporan induk tidak valid.',
            'duplicate_of_id.exists' => 'Laporan induk tidak ditemukan.',
            'duplicate_note.max' => 'Catatan maksimal :max karakter.',
        ]);

        $parent = DamageReport::findOrFail($data['duplicate_of_id']);

        try {
            $duplicates->markAsDuplicate($report, $parent, $request->user(), $data['duplicate_note'] ?? null);
        } catch (InvalidDuplicateException|InvalidStatusTransitionException $e) {
            return redirect()->route('moderation.index', $this->queueQuery($request) + ['report' => $report->id])
                ->with('error', $e->getMessage());
        }

        return redirect()->route('moderation.index', $this->queueQuery($request))->with('success',
            'Laporan '.ReportPresenter::code($report->id).' ditandai sebagai duplikat dari '.ReportPresenter::code($parent->id).'.');
    }

    /** PBI-25: teruskan ulang laporan "Terverifikasi" yang tertunda (mis. setelah admin menugaskan petugas). */
    public function forward(Request $request, DamageReport $report): RedirectResponse
    {
        Gate::authorize('moderate-reports');

        $outcome = $this->forwarding->forward($report, $request->user());
        $report->refresh();
        $code = ReportPresenter::code($report->id);

        if (! $outcome->isForwarded()) {
            return redirect()->route('moderation.index', $this->queueQuery($request) + ['report' => $report->id])
                ->with('error', "Laporan {$code} belum diteruskan. ".$outcome->message($this->forwarding->provinceFor($report)));
        }

        return redirect()->route('moderation.index', $this->queueQuery($request) + ['report' => $report->id])
            ->with('success', "Laporan {$code} telah diteruskan ke instansi Provinsi {$report->forwarded_province}.");
    }

    private function approvedMessage(DamageReport $report): string
    {
        $report->refresh();
        $code = ReportPresenter::code($report->id);

        if ($report->status === ReportStatus::Forwarded->value) {
            return "Laporan {$code} disetujui dan diteruskan ke instansi Provinsi {$report->forwarded_province}.";
        }

        $outcome = $this->forwarding->check($report);

        return "Laporan {$code} disetujui dan berstatus Terverifikasi. "
            .$outcome->message($this->forwarding->provinceFor($report));
    }

    private function apply(
        Request $request,
        DamageReport $report,
        ReportStatus $to,
        array $notes,
        array $attributes,
        string|Closure $success,
    ): RedirectResponse {
        try {
            $this->statuses->transition(
                $report,
                $to,
                $request->user(),
                collect($notes)->filter(fn ($n) => filled($n))->map(fn ($n) => trim($n))->join("\n") ?: null,
                $attributes,
            );
        } catch (InvalidStatusTransitionException $e) {
            return redirect()->route('moderation.index', $this->queueQuery($request) + ['report' => $report->id])
                ->with('error', $e->getMessage());
        }

        // Tanpa "report" → kartu teratas antrean (laporan berikutnya) otomatis terpilih.
        return redirect()->route('moderation.index', $this->queueQuery($request))
            ->with('success', $success instanceof Closure ? $success($report) : $success);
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
