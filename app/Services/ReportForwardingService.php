<?php

namespace App\Services;

use App\Enums\ForwardingOutcome;
use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * PBI-25: meneruskan laporan terverifikasi ke instansi yang bertanggung jawab atas
 * provinsi situs. "Instansi" = akun aktif dengan role "instansi" yang ditugaskan ke
 * provinsi tersebut oleh admin (tabel user_provinces, menu Kelola Pengguna).
 *
 * Perubahan status tetap lewat ReportStatusService supaya riwayat & event tercatat.
 */
class ReportForwardingService
{
    public const AGENCY_ROLE = 'instansi';

    public function __construct(private readonly ReportStatusService $statuses) {}

    /** Petugas instansi aktif untuk sebuah provinsi (pencocokan tanpa membedakan huruf besar/kecil). */
    public function officersFor(?string $province): Collection
    {
        $province = $this->normalize($province);

        if ($province === null) {
            return collect();
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $q) => $q->where('name', self::AGENCY_ROLE))
            ->whereHas('provinces', fn (Builder $q) => $q->whereRaw('LOWER(TRIM(province)) = ?', [mb_strtolower($province)]))
            ->orderBy('name')
            ->get();
    }

    /** Provinsi tujuan sebuah laporan: provinsi situsnya. */
    public function provinceFor(DamageReport $report): ?string
    {
        return $this->normalize($report->site()->value('province'));
    }

    /** Periksa apakah laporan dapat diteruskan sekarang, tanpa mengubah apa pun. */
    public function check(DamageReport $report): ForwardingOutcome
    {
        return match (true) {
            $report->status !== ReportStatus::Verified->value => ForwardingOutcome::NotVerified,
            ($province = $this->provinceFor($report)) === null => ForwardingOutcome::MissingProvince,
            $this->officersFor($province)->isEmpty() => ForwardingOutcome::NoAgency,
            default => ForwardingOutcome::Forwarded,
        };
    }

    /**
     * Teruskan laporan bila memungkinkan. Bila belum ada instansi untuk provinsinya,
     * laporan tetap "Terverifikasi" dan dapat diteruskan ulang nanti.
     */
    public function forward(DamageReport $report, ?User $actor = null): ForwardingOutcome
    {
        $outcome = $this->check($report);

        if (! $outcome->isForwarded()) {
            return $outcome;
        }

        $province = $this->provinceFor($report);
        $officers = $this->officersFor($province);

        $this->statuses->transition(
            $report,
            ReportStatus::Forwarded,
            $actor,
            "Diteruskan ke instansi Provinsi {$province} ({$officers->count()} petugas).",
            ['forwarded_province' => $province, 'forwarded_at' => now()],
        );

        return ForwardingOutcome::Forwarded;
    }

    /**
     * Teruskan semua laporan "Terverifikasi" yang tertunda, mis. setelah admin
     * menambahkan petugas instansi untuk sebuah provinsi.
     *
     * @return array<string, int> jumlah per hasil (nilai ForwardingOutcome)
     */
    public function forwardPending(): array
    {
        $summary = array_fill_keys(array_map(fn (ForwardingOutcome $o) => $o->value, ForwardingOutcome::cases()), 0);

        DamageReport::query()
            ->where('status', ReportStatus::Verified->value)
            ->orderBy('id')
            ->each(function (DamageReport $report) use (&$summary) {
                $summary[$this->forward($report)->value]++;
            });

        return $summary;
    }

    private function normalize(?string $province): ?string
    {
        $province = trim((string) $province);

        return $province === '' ? null : $province;
    }
}
