<?php

namespace App\Services;

use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Models\HeritageSite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;

/**
 * Layanan daftar situs paling terancam (PBI #41 — Top Threatened Sites).
 *
 * Menggunakan nilai threat_score dan status yang tersimpan pada model HeritageSite
 * hasil mekanisme proyek (tanpa rumus alternatif), diurutkan menurun secara deterministik,
 * serta menerapkan pembatasan yurisdiksi Agency di level query backend.
 */
class ThreatenedSitesService
{
    public const DEFAULT_LIMIT = 10;

    public const MAX_LIMIT = 50;

    public function __construct(
        private readonly ReportStatisticsService $statistics,
    ) {}

    /**
     * Query situs yang memiliki skor ancaman valid dalam cakupan akses pengguna.
     *
     * Situs tanpa skor (threat_score IS NULL atau bernilai 0 dengan score_updated_at NULL)
     * dikecualikan agar tidak tampil seolah memiliki ancaman tinggi.
     *
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function topSitesQuery(User $user, array $filters = []): Builder
    {
        $query = $this->scopedSitesQuery($user, $filters);

        $query->whereNotNull('threat_score')
            ->where(function (Builder $q): void {
                $q->where('threat_score', '>', 0)
                    ->orWhereNotNull('score_updated_at');
            });

        $status = filled($filters['site_status'] ?? null)
            ? (string) $filters['site_status']
            : (filled($filters['status'] ?? null) ? (string) $filters['status'] : null);

        if (filled($status) && SiteStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        return $query
            ->orderByDesc('threat_score')
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * Menghitung jumlah situs dalam cakupan akses yang belum memiliki skor ancaman.
     *
     * @param  array<string, mixed>  $filters
     */
    public function unscoredSitesCount(User $user, array $filters = []): int
    {
        return $this->scopedSitesQuery($user, $filters)
            ->where(function (Builder $q): void {
                $q->whereNull('threat_score')
                    ->orWhere(function (Builder $zero): void {
                        $zero->where('threat_score', '<=', 0)
                            ->whereNull('score_updated_at');
                    });
            })
            ->count();
    }

    /**
     * Mengambil daftar situs paling terancam beserta metadata dan pesan keadaan kosong.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     meta: array{
     *         total_scored: int,
     *         returned: int,
     *         limit: int,
     *         unscored_excluded: int,
     *         is_global: bool,
     *         allowed_provinces: list<string>
     *     },
     *     empty_message: ?string
     * }
     */
    public function topSites(User $user, array $filters = [], int $limit = self::DEFAULT_LIMIT): array
    {
        $clampedLimit = max(1, min(self::MAX_LIMIT, $limit));
        $baseQuery = $this->topSitesQuery($user, $filters);

        $totalScored = (clone $baseQuery)->count();
        $unscoredExcluded = $this->unscoredSitesCount($user, $filters);

        $sites = $baseQuery
            ->limit($clampedLimit)
            ->get([
                'id',
                'name',
                'type',
                'category',
                'province',
                'city',
                'status',
                'threat_score',
                'score_updated_at',
            ]);

        $items = $sites->map(fn (HeritageSite $site): array => $this->formatSite($site))->values()->all();

        $allowedProvinces = $user->hasGlobalStatisticsAccess() ? [] : $user->assignedProvinces();

        return [
            'items' => $items,
            'meta' => [
                'total_scored' => $totalScored,
                'returned' => count($items),
                'limit' => $clampedLimit,
                'unscored_excluded' => $unscoredExcluded,
                'is_global' => $user->hasGlobalStatisticsAccess(),
                'allowed_provinces' => $allowedProvinces,
            ],
            'empty_message' => $items === []
                ? $this->buildEmptyMessage($user, $unscoredExcluded)
                : null,
        ];
    }

    public function resolveStatus(HeritageSite $site): SiteStatus
    {
        return SiteStatus::tryFrom((string) $site->status)
            ?? SiteStatus::fromScore((float) $site->threat_score);
    }

    public function buildEmptyMessage(User $user, int $unscoredExcluded): string
    {
        if (! $user->hasGlobalStatisticsAccess() && $user->assignedProvinces() === []) {
            return 'Akun Agency Anda belum memiliki penugasan provinsi yurisdiksi sehingga belum ada situs yang dapat ditampilkan.';
        }

        if ($unscoredExcluded > 0) {
            return "Belum ada situs dengan skor ancaman aktif pada cakupan ini ({$unscoredExcluded} situs belum memiliki skor ancaman dan tidak ditampilkan sebagai situs terancam).";
        }

        return 'Belum ada situs dengan skor ancaman yang memenuhi filter dan cakupan wilayah saat ini.';
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSite(HeritageSite $site): array
    {
        $status = $this->resolveStatus($site);
        $type = SiteType::tryFrom((string) $site->type);

        return [
            'id' => $site->id,
            'name' => $site->name,
            'type' => $site->type,
            'type_label' => $type?->label() ?? $site->type,
            'province' => filled($site->province) ? $site->province : ReportStatisticsService::UNKNOWN_PROVINCE_LABEL,
            'city' => $site->city,
            'threat_score' => round((float) $site->threat_score, 2),
            'status' => $status->value,
            'status_label' => $status->label(),
            'score_range' => $status->scoreRange(),
            'score_updated_at' => filled($site->score_updated_at)
                ? CarbonImmutable::parse($site->score_updated_at, (string) config('app.timezone', 'UTC'))->toIso8601String()
                : null,
            'detail_url' => Route::has('sites.show') ? route('sites.show', $site) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    private function scopedSitesQuery(User $user, array $filters): Builder
    {
        if (! $user->is_active || ! $user->hasAnyRole(['admin', 'superadmin', 'instansi'])) {
            throw new AuthorizationException('Pengguna tidak berhak mengakses daftar situs terancam.');
        }

        $requestedProvince = filled($filters['province'] ?? null)
            ? trim((string) $filters['province'])
            : null;

        $query = HeritageSite::query();

        if ($user->hasGlobalStatisticsAccess()) {
            if ($requestedProvince === ReportStatisticsService::UNKNOWN_PROVINCE_KEY) {
                $query->where(function (Builder $q): void {
                    $q->whereNull('province')
                        ->orWhereRaw("TRIM(province) = ''");
                });
            } elseif (filled($requestedProvince)) {
                $query->where('province', $requestedProvince);
            }

            return $query;
        }

        $allowedProvinces = $user->assignedProvinces();

        if ($allowedProvinces === []) {
            return $query->whereRaw('1 = 0');
        }

        $query->whereIn('province', $allowedProvinces);

        if (filled($requestedProvince)) {
            if (! in_array($requestedProvince, $allowedProvinces, true)) {
                return $query->whereRaw('1 = 0');
            }

            $query->where('province', $requestedProvince);
        }

        return $query;
    }
}
