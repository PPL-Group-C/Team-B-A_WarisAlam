<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\DamageReport;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * SATU-SATUNYA tempat untuk mengubah status laporan.
 * Fitur lain (penerusan ke instansi, tindak lanjut instansi) wajib lewat service ini
 * supaya riwayat & event selalu tercatat.
 */
class ReportStatusService
{
    /** Pesan saat staf mencoba memutuskan laporan yang ia kirim sendiri. */
    public const OWN_REPORT_MESSAGE = 'Anda tidak bisa memproses laporan Anda sendiri. Minta moderator lain memeriksanya.';

    /** @var array<string, list<ReportStatus>> */
    private const TRANSITIONS = [
        'pending' => [ReportStatus::Verified, ReportStatus::Rejected],
        'verified' => [ReportStatus::Forwarded],
        'forwarded' => [ReportStatus::InProgress],
        'in_progress' => [ReportStatus::Resolved],
        'rejected' => [],
        'resolved' => [],
    ];

    /** @return list<ReportStatus> */
    public function allowedTransitions(DamageReport $report): array
    {
        return self::TRANSITIONS[$report->status] ?? [];
    }

    public function canTransition(DamageReport $report, ReportStatus $to): bool
    {
        return in_array($to, $this->allowedTransitions($report), true);
    }

    /**
     * Pelapor tidak boleh memutuskan laporannya sendiri (setujui, tolak, tandai duplikat),
     * apa pun perannya. Dipakai oleh penjaga transisi dan oleh tampilan moderasi.
     */
    public function isOwnPendingReport(DamageReport $report, ?User $actor): bool
    {
        return $actor !== null
            && $report->status === ReportStatus::Pending->value
            && (int) $actor->getKey() === (int) $report->user_id;
    }

    /**
     * @param  array<string, mixed>  $attributes  kolom lain yang ikut diperbarui secara atomik
     *                                            (mis. rejection_reason)
     *
     * @throws InvalidStatusTransitionException
     */
    public function transition(
        DamageReport $report,
        ReportStatus $to,
        ?User $actor = null,
        ?string $note = null,
        array $attributes = [],
    ): DamageReport {
        $this->transitionWithHistory($report, $to, $actor, $note, $attributes);

        return $report;
    }

    /**
     * Sama dengan transition(), tetapi mengembalikan baris riwayat yang baru dibuat
     * sehingga pemanggil dapat melampirkan data tambahan secara langsung
     * (mis. foto bukti tindak lanjut instansi, PBI-27) tanpa mencarinya ulang.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidStatusTransitionException
     */
    public function transitionWithHistory(
        DamageReport $report,
        ReportStatus $to,
        ?User $actor = null,
        ?string $note = null,
        array $attributes = [],
    ): ReportStatusHistory {
        $note = filled($note) ? trim($note) : null;

        [$fresh, $history] = DB::transaction(function () use ($report, $to, $actor, $note, $attributes) {
            // Kunci baris supaya dua moderator tidak memproses laporan yang sama bersamaan.
            $locked = DamageReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->canTransition($locked, $to)) {
                throw InvalidStatusTransitionException::between($locked->status, $to);
            }

            $from = ReportStatus::from($locked->status);

            // Pelapor tidak boleh memutuskan laporannya sendiri, apa pun perannya.
            if ($this->isOwnPendingReport($locked, $actor)) {
                throw new InvalidStatusTransitionException(self::OWN_REPORT_MESSAGE);
            }

            $locked->forceFill($attributes);
            $locked->status = $to->value;

            if ($from === ReportStatus::Pending) {
                $locked->moderated_by = $actor?->getKey();
                $locked->moderated_at = now();
            }

            $locked->save();

            $history = $locked->statusHistories()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'changed_by' => $actor?->getKey(),
                'note' => $note,
            ]);

            // TODO: catat juga ke spatie/laravel-activitylog setelah paket dipasang tim fondasi.

            ReportStatusChanged::dispatch($locked, $from, $to, $actor, $note);

            return [$locked, $history];
        });

        // Sinkronkan instance milik pemanggil.
        $report->setRawAttributes($fresh->getAttributes(), true);

        return $history;
    }

    /**
     * Ubah status sambil melampirkan foto bukti ke baris riwayatnya. Dipakai oleh
     * tindak lanjut instansi (PBI-27) dan konfirmasi selesai moderator (PBI-23),
     * sehingga keduanya mengikuti aturan bukti yang sama. Foto yang sudah tersimpan
     * dihapus lagi bila perubahan status gagal, jadi tidak ada berkas yatim.
     *
     * @param  list<UploadedFile>  $photos
     *
     * @throws InvalidStatusTransitionException
     */
    public function transitionWithEvidence(
        DamageReport $report,
        ReportStatus $to,
        ?User $actor,
        ?string $note,
        array $photos,
    ): ReportStatusHistory {
        if (! $this->canTransition($report, $to)) {
            throw InvalidStatusTransitionException::between($report->status, $to);
        }

        $uploads = array_map(fn (UploadedFile $file) => [
            'path' => $file->store("reports/{$report->getKey()}/progress", 'public'),
            'original_name' => $file->getClientOriginalName(),
            'size_kb' => (int) ceil($file->getSize() / 1024),
        ], $photos);

        try {
            return DB::transaction(function () use ($report, $to, $actor, $note, $uploads) {
                $history = $this->transitionWithHistory($report, $to, $actor, $note);

                if ($uploads !== []) {
                    $history->photos()->createMany($uploads);
                }

                return $history;
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete(array_column($uploads, 'path'));

            throw $e;
        }
    }
}
