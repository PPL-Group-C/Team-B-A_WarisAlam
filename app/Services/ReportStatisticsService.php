<?php

namespace App\Services;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Layanan agregasi statistik dan grafik laporan kerusakan (PBI #40).
 *
 * Seluruh query agregasi dijalankan langsung di database dan menerapkan
 * pembatasan yurisdiksi provinsi secara ketat untuk peran Agency (instansi).
 */
class ReportStatisticsService
{
    public const PERIOD_12_MONTHS = '12_months';

    public const PERIOD_6_MONTHS = '6_months';

    public const PERIOD_30_DAYS = '30_days';

    public const PERIOD_THIS_YEAR = 'this_year';

    public const PERIOD_ALL = 'all';

    public const PERIOD_CUSTOM = 'custom';

    public const UNKNOWN_PROVINCE_KEY = '__unknown__';

    public const UNKNOWN_PROVINCE_LABEL = 'Wilayah Tidak Diketahui';

    public const UNCATEGORIZED_KEY = '__uncategorized__';

    public const UNCATEGORIZED_LABEL = 'Tidak Dikategorikan';

    public const STATUS_VERIFIED_GROUP = 'verified_group';

    /**
     * @return array<string, string>
     */
    public function periodOptions(): array
    {
        $year = CarbonImmutable::now($this->timezone())->year;

        return [
            self::PERIOD_12_MONTHS => '12 Bulan Terakhir',
            self::PERIOD_6_MONTHS => '6 Bulan Terakhir',
            self::PERIOD_30_DAYS => '30 Hari Terakhir',
            self::PERIOD_THIS_YEAR => "Tahun Berjalan ({$year})",
            self::PERIOD_ALL => 'Semua Periode',
            self::PERIOD_CUSTOM => 'Rentang Tanggal Kustom',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        $options = [
            self::STATUS_VERIFIED_GROUP => 'Terverifikasi & Ditangani',
            'submitted' => 'Terkirim (Belum Kurasi)',
        ];

        foreach (ReportStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public function categoryOptions(): array
    {
        $options = [];

        foreach (DamageCategory::cases() as $category) {
            $options[$category->value] = $category->label();
        }

        return $options;
    }

    /**
     * Daftar provinsi yang boleh dipilih pada filter sesuai hak akses user.
     *
     * @return array<string, string>
     */
    public function provinceOptionsFor(User $user): array
    {
        $this->assertAuthorizedUser($user);

        if (! $user->hasGlobalStatisticsAccess()) {
            $options = [];
            foreach ($user->assignedProvinces() as $province) {
                $options[$province] = $province;
            }

            return $options;
        }

        $provinces = HeritageSite::query()
            ->whereNotNull('province')
            ->whereRaw("TRIM(province) != ''")
            ->distinct()
            ->orderBy('province')
            ->pluck('province')
            ->all();

        $options = [];
        foreach ($provinces as $province) {
            $options[$province] = $province;
        }

        $hasUnknown = HeritageSite::query()
            ->where(function ($query): void {
                $query->whereNull('province')
                    ->orWhereRaw("TRIM(province) = ''");
            })
            ->exists();

        if ($hasUnknown) {
            $options[self::UNKNOWN_PROVINCE_KEY] = self::UNKNOWN_PROVINCE_LABEL;
        }

        return $options;
    }

    /**
     * Validasi otorisasi eksplisit ketika pengguna meminta filter provinsi tertentu lewat endpoint.
     *
     * @throws AuthorizationException
     */
    public function assertProvinceAuthorized(User $user, ?string $province): void
    {
        $this->assertAuthorizedUser($user);

        $province = filled($province) ? trim($province) : null;

        if ($user->hasGlobalStatisticsAccess() || blank($province)) {
            return;
        }

        if (! in_array($province, $user->assignedProvinces(), true)) {
            throw new AuthorizationException('Anda tidak berhak mengakses statistik wilayah di luar yurisdiksi Anda.');
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{period: string, start_date: ?string, end_date: ?string, province: ?string, category: ?string, status: ?string}
     */
    public function normalizeFilters(array $filters): array
    {
        $period = (string) ($filters['period'] ?? self::PERIOD_12_MONTHS);
        if (! array_key_exists($period, $this->periodOptions())) {
            $period = self::PERIOD_12_MONTHS;
        }

        $startDate = filled($filters['start_date'] ?? null) ? (string) $filters['start_date'] : null;
        $endDate = filled($filters['end_date'] ?? null) ? (string) $filters['end_date'] : null;
        $province = filled($filters['province'] ?? null) ? trim((string) $filters['province']) : null;
        $category = filled($filters['category'] ?? null) ? (string) $filters['category'] : null;
        $status = filled($filters['status'] ?? null) ? (string) $filters['status'] : null;

        return [
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'province' => $province,
            'category' => $category,
            'status' => $status,
        ];
    }

    /**
     * Agregasi jumlah laporan per kategori (FR-40.1).
     *
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, values: list<int>, keys: list<string>, total: int}
     */
    public function byCategory(User $user, array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);

        $rows = $this->baseQuery($user, $normalized)
            ->selectRaw('COALESCE(damage_reports.category, ?) as category_key', [self::UNCATEGORIZED_KEY])
            ->selectRaw('COUNT(*) as total')
            ->groupBy('category_key')
            ->pluck('total', 'category_key')
            ->map(fn ($count): int => (int) $count);

        if ($rows->isEmpty()) {
            return [
                'labels' => [],
                'values' => [],
                'keys' => [],
                'total' => 0,
            ];
        }

        $orderedKeys = array_map(fn (DamageCategory $c): string => $c->value, DamageCategory::cases());
        $labels = [];
        $values = [];
        $keys = [];

        foreach ($orderedKeys as $key) {
            if (! $rows->has($key)) {
                continue;
            }

            $enum = DamageCategory::from($key);
            $keys[] = $key;
            $labels[] = $enum->label();
            $values[] = $rows->get($key, 0);
        }

        foreach ($rows as $key => $count) {
            if (in_array((string) $key, $orderedKeys, true)) {
                continue;
            }

            $keys[] = (string) $key;
            $labels[] = $key === self::UNCATEGORIZED_KEY
                ? self::UNCATEGORIZED_LABEL
                : (string) $key;
            $values[] = $count;
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'keys' => $keys,
            'total' => array_sum($values),
        ];
    }

    /**
     * Agregasi tren jumlah laporan per bulan kalender (FR-40.2).
     *
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, values: list<int>, keys: list<string>, total: int}
     */
    public function byMonth(User $user, array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);
        $query = $this->baseQuery($user, $normalized);
        $monthExpression = $this->monthBucketExpression($query);

        $rows = $query
            ->whereNotNull('damage_reports.created_at')
            ->selectRaw("{$monthExpression} as month_key")
            ->selectRaw('COUNT(*) as total')
            ->groupBy('month_key')
            ->orderBy('month_key')
            ->pluck('total', 'month_key')
            ->map(fn ($count): int => (int) $count);

        $total = $rows->sum();

        if ($total === 0) {
            return [
                'labels' => [],
                'values' => [],
                'keys' => [],
                'total' => 0,
            ];
        }

        [$start, $end] = $this->resolveDateBounds($normalized);
        $monthKeys = $this->buildMonthSequence($rows->keys()->all(), $start, $end);

        $labels = [];
        $values = [];
        $keys = [];

        foreach ($monthKeys as $monthKey) {
            $keys[] = $monthKey;
            $labels[] = $this->formatMonthLabel($monthKey);
            $values[] = $rows->get($monthKey, 0);
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'keys' => $keys,
            'total' => $total,
        ];
    }

    /**
     * Agregasi jumlah laporan per wilayah/provinsi dalam cakupan akses user (FR-40.3 - FR-40.5).
     *
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, values: list<int>, keys: list<string>, total: int}
     */
    public function byRegion(User $user, array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);

        $rows = $this->baseQuery($user, $normalized)
            ->selectRaw($this->regionKeySql().' as region_key', [self::UNKNOWN_PROVINCE_KEY])
            ->selectRaw('COUNT(*) as total')
            ->groupBy('region_key')
            ->orderByDesc('total')
            ->orderBy('region_key')
            ->get();

        if ($rows->isEmpty()) {
            return [
                'labels' => [],
                'values' => [],
                'keys' => [],
                'total' => 0,
            ];
        }

        $labels = [];
        $values = [];
        $keys = [];

        foreach ($rows as $row) {
            $key = (string) $row->region_key;
            $keys[] = $key;
            $labels[] = $key === self::UNKNOWN_PROVINCE_KEY ? self::UNKNOWN_PROVINCE_LABEL : $key;
            $values[] = (int) $row->total;
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'keys' => $keys,
            'total' => array_sum($values),
        ];
    }

    /**
     * Statistik laporan per wilayah lengkap dengan pecahan kategori, bulan,
     * wilayah tanpa laporan, dan penanganan laporan tanpa provinsi (PBI #42).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     filters: array{period: string, start_date: ?string, end_date: ?string, province: ?string, category: ?string, status: ?string},
     *     scope: array{is_global: bool, allowed_provinces: list<string>, period_label: string, active_province: ?string},
     *     summary: array{
     *         total_reports: int,
     *         total_regions: int,
     *         regions_with_reports: int,
     *         regions_without_reports: int,
     *         unknown_province_reports: int
     *     },
     *     regions: list<array<string, mixed>>,
     *     empty_message: ?string
     * }
     */
    public function regionalStatistics(User $user, array $filters = []): array
    {
        $this->assertAuthorizedUser($user);

        $normalized = $this->normalizeFilters($filters);
        $reportTotals = $this->regionReportTotals($user, $normalized);
        $siteCounts = $this->siteCountsByRegion($user, $normalized);
        $categoryBreakdowns = $this->regionCategoryBreakdowns($user, $normalized);
        $monthlyBreakdowns = $this->regionMonthlyBreakdowns($user, $normalized);

        $regionKeys = $this->resolveRelevantRegionKeys($user, $normalized, $reportTotals, $siteCounts);

        $regions = [];
        $totalReports = 0;
        $regionsWithReports = 0;
        $regionsWithoutReports = 0;
        $unknownProvinceReports = 0;

        foreach ($regionKeys as $key) {
            $totals = $reportTotals[$key] ?? [
                'total' => 0,
                'verified' => 0,
                'pending' => 0,
                'rejected' => 0,
            ];

            $isUnknown = $key === self::UNKNOWN_PROVINCE_KEY;
            $label = $isUnknown ? self::UNKNOWN_PROVINCE_LABEL : $key;
            $categories = $categoryBreakdowns[$key] ?? [];
            $months = $monthlyBreakdowns[$key] ?? [];

            $topCategory = ['key' => null, 'label' => null, 'count' => 0];
            foreach ($categories as $cat) {
                if ($cat['count'] > $topCategory['count']) {
                    $topCategory = $cat;
                }
            }

            $count = $totals['total'];
            $totalReports += $count;
            if ($count > 0) {
                $regionsWithReports++;
            } else {
                $regionsWithoutReports++;
            }

            if ($isUnknown) {
                $unknownProvinceReports += $count;
            }

            $regions[] = [
                'region_key' => $key,
                'province' => $label,
                'is_unknown' => $isUnknown,
                'sites_count' => $siteCounts[$key] ?? 0,
                'total_reports' => $count,
                'verified_reports' => $totals['verified'],
                'pending_reports' => $totals['pending'],
                'rejected_reports' => $totals['rejected'],
                'has_reports' => $count > 0,
                'top_category' => $topCategory,
                'categories' => $categories,
                'months' => $months,
            ];
        }

        usort($regions, function (array $a, array $b): int {
            if ($a['total_reports'] !== $b['total_reports']) {
                return $b['total_reports'] <=> $a['total_reports'];
            }

            if ($a['is_unknown'] !== $b['is_unknown']) {
                return $a['is_unknown'] <=> $b['is_unknown'];
            }

            return strcmp($a['province'], $b['province']);
        });

        $scope = [
            'is_global' => $user->hasGlobalStatisticsAccess(),
            'allowed_provinces' => $user->hasGlobalStatisticsAccess() ? [] : $user->assignedProvinces(),
            'period_label' => $this->describePeriod($normalized),
            'active_province' => $normalized['province'],
        ];

        $emptyMessage = $regions === []
            ? $this->buildRegionalEmptyMessage($user, $normalized)
            : ($totalReports === 0
                ? 'Seluruh wilayah pada cakupan dan filter aktif memiliki 0 laporan.'
                : null);

        return [
            'filters' => $normalized,
            'scope' => $scope,
            'summary' => [
                'total_reports' => $totalReports,
                'total_regions' => count($regions),
                'regions_with_reports' => $regionsWithReports,
                'regions_without_reports' => $regionsWithoutReports,
                'unknown_province_reports' => $unknownProvinceReports,
            ],
            'regions' => $regions,
            'empty_message' => $emptyMessage,
        ];
    }

    /**
     * Ringkasan statistik yang konsisten dengan seluruh grafik pada filter yang sama.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     total_reports: int,
     *     top_category: array{label: ?string, count: int},
     *     regions_count: int,
     *     top_region: array{label: ?string, count: int},
     *     scope: array{is_global: bool, allowed_provinces: list<string>, period_label: string, active_province: ?string}
     * }
     */
    public function summary(User $user, array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);
        $categoryData = $this->byCategory($user, $normalized);
        $regionData = $this->byRegion($user, $normalized);

        $topCategoryLabel = null;
        $topCategoryCount = 0;

        if ($categoryData['total'] > 0) {
            $maxIndex = array_keys($categoryData['values'], max($categoryData['values']))[0];
            $topCategoryLabel = $categoryData['labels'][$maxIndex];
            $topCategoryCount = $categoryData['values'][$maxIndex];
        }

        $topRegionLabel = null;
        $topRegionCount = 0;

        if ($regionData['total'] > 0) {
            $topRegionLabel = $regionData['labels'][0];
            $topRegionCount = $regionData['values'][0];
        }

        return [
            'total_reports' => $categoryData['total'],
            'top_category' => [
                'label' => $topCategoryLabel,
                'count' => $topCategoryCount,
            ],
            'regions_count' => count($regionData['keys']),
            'top_region' => [
                'label' => $topRegionLabel,
                'count' => $topRegionCount,
            ],
            'scope' => [
                'is_global' => $user->hasGlobalStatisticsAccess(),
                'allowed_provinces' => $user->hasGlobalStatisticsAccess() ? [] : $user->assignedProvinces(),
                'period_label' => $this->describePeriod($normalized),
                'active_province' => $normalized['province'],
            ],
        ];
    }

    /**
     * Paket data lengkap untuk endpoint API / export konsisten.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function reportChartsPayload(User $user, array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);
        $summary = $this->summary($user, $normalized);

        return [
            'filters' => $normalized,
            'scope' => $summary['scope'],
            'summary' => [
                'total_reports' => $summary['total_reports'],
                'top_category' => $summary['top_category'],
                'regions_count' => $summary['regions_count'],
                'top_region' => $summary['top_region'],
            ],
            'charts' => [
                'category' => $this->byCategory($user, $normalized),
                'monthly' => $this->byMonth($user, $normalized),
                'region' => $this->byRegion($user, $normalized),
            ],
        ];
    }

    public function describePeriod(array $filters): string
    {
        $normalized = $this->normalizeFilters($filters);
        $period = $normalized['period'];

        if ($period === self::PERIOD_CUSTOM) {
            $start = $normalized['start_date'] ? $this->parseDate($normalized['start_date'])?->format('d/m/Y') : null;
            $end = $normalized['end_date'] ? $this->parseDate($normalized['end_date'])?->format('d/m/Y') : null;

            if ($start && $end) {
                return "{$start} – {$end}";
            }
            if ($start) {
                return "Mulai {$start}";
            }
            if ($end) {
                return "Sampai {$end}";
            }
        }

        return $this->periodOptions()[$period] ?? '12 Bulan Terakhir';
    }

    /**
     * Query dasar untuk seluruh agregasi: menerapkan otorisasi peran, yurisdiksi Agency,
     * pengecualian draft, rentang tanggal, kategori, dan status.
     *
     * @param  array{period: string, start_date: ?string, end_date: ?string, province: ?string, category: ?string, status: ?string}  $filters
     */
    private function baseQuery(User $user, array $filters): Builder
    {
        $this->assertAuthorizedUser($user);

        $table = (new DamageReport)->getTable();
        $siteTable = (new HeritageSite)->getTable();

        $query = DB::table($table)
            ->leftJoin($siteTable, "{$table}.heritage_site_id", '=', "{$siteTable}.id");

        $this->applyJurisdictionScope($query, $user, $filters['province'], $siteTable);
        $this->applyStatusFilter($query, $filters['status'], $table);
        $this->applyCategoryFilter($query, $filters['category'], $table);
        $this->applyDateRangeFilter($query, $filters, $table);

        return $query;
    }

    private function applyJurisdictionScope(Builder $query, User $user, ?string $requestedProvince, string $siteTable): void
    {
        if ($user->hasGlobalStatisticsAccess()) {
            if ($requestedProvince === self::UNKNOWN_PROVINCE_KEY) {
                $query->where(function (Builder $q) use ($siteTable): void {
                    $q->whereNull("{$siteTable}.province")
                        ->orWhereRaw("TRIM({$siteTable}.province) = ''");
                });
            } elseif (filled($requestedProvince)) {
                $query->where("{$siteTable}.province", $requestedProvince);
            }

            return;
        }

        $allowedProvinces = $user->assignedProvinces();

        if ($allowedProvinces === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn("{$siteTable}.province", $allowedProvinces);

        if (filled($requestedProvince)) {
            if (! in_array($requestedProvince, $allowedProvinces, true)) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->where("{$siteTable}.province", $requestedProvince);
        }
    }

    private function applyStatusFilter(Builder $query, ?string $status, string $table): void
    {
        if (blank($status)) {
            // Asumsi PRD Rule 9.5 & konvensi feed publik: hitung seluruh laporan masuk selain draft pribadi.
            $query->where("{$table}.status", '!=', 'draft');

            return;
        }

        if ($status === self::STATUS_VERIFIED_GROUP) {
            $query->whereIn("{$table}.status", ReportStatus::values(ReportStatus::accepted()));

            return;
        }

        $query->where("{$table}.status", $status);
    }

    private function applyCategoryFilter(Builder $query, ?string $category, string $table): void
    {
        if (blank($category)) {
            return;
        }

        if (DamageCategory::tryFrom($category) !== null) {
            $query->where("{$table}.category", $category);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    /**
     * @param  array{period: string, start_date: ?string, end_date: ?string}  $filters
     */
    private function applyDateRangeFilter(Builder $query, array $filters, string $table): void
    {
        [$start, $end] = $this->resolveDateBounds($filters);

        if ($start !== null) {
            $query->where("{$table}.created_at", '>=', $start->format('Y-m-d H:i:s'));
        }

        if ($end !== null) {
            $query->where("{$table}.created_at", '<=', $end->format('Y-m-d H:i:s'));
        }
    }

    /**
     * @param  array{period: string, start_date: ?string, end_date: ?string}  $filters
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    private function resolveDateBounds(array $filters): array
    {
        $now = CarbonImmutable::now($this->timezone());

        return match ($filters['period']) {
            self::PERIOD_12_MONTHS => [$now->subMonthsNoOverflow(11)->startOfMonth(), $now->endOfMonth()],
            self::PERIOD_6_MONTHS => [$now->subMonthsNoOverflow(5)->startOfMonth(), $now->endOfMonth()],
            self::PERIOD_30_DAYS => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            self::PERIOD_THIS_YEAR => [$now->startOfYear(), $now->endOfYear()],
            self::PERIOD_CUSTOM => [
                $this->parseDate($filters['start_date'])?->startOfDay(),
                $this->parseDate($filters['end_date'])?->endOfDay(),
            ],
            default => [null, null],
        };
    }

    private function parseDate(?string $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, $this->timezone());
        } catch (\Throwable) {
            return null;
        }
    }

    private function monthBucketExpression(Builder $query): string
    {
        return match ($query->getConnection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', damage_reports.created_at)",
            'pgsql' => "to_char(damage_reports.created_at, 'YYYY-MM')",
            default => "DATE_FORMAT(damage_reports.created_at, '%Y-%m')",
        };
    }

    /**
     * @param  list<string>  $presentMonthKeys
     * @return list<string>
     */
    private function buildMonthSequence(array $presentMonthKeys, ?CarbonImmutable $start, ?CarbonImmutable $end): array
    {
        $validPresent = array_values(array_filter(
            $presentMonthKeys,
            fn ($key): bool => is_string($key) && preg_match('/^\d{4}-\d{2}$/', $key) === 1
        ));
        sort($validPresent);

        if ($start === null && $end === null) {
            if ($validPresent === []) {
                return [];
            }

            $start = CarbonImmutable::createFromFormat('Y-m', $validPresent[0], $this->timezone())->startOfMonth();
            $end = CarbonImmutable::createFromFormat('Y-m', $validPresent[count($validPresent) - 1], $this->timezone())->startOfMonth();
        } else {
            $start = ($start ?? CarbonImmutable::createFromFormat('Y-m', $validPresent[0], $this->timezone()))->startOfMonth();
            $end = ($end ?? CarbonImmutable::createFromFormat('Y-m', $validPresent[count($validPresent) - 1], $this->timezone()))->startOfMonth();
        }

        if ($start->greaterThan($end)) {
            return $validPresent;
        }

        $sequence = [];
        $cursor = $start;
        $safetyCounter = 0;

        while ($cursor->lessThanOrEqualTo($end) && $safetyCounter < 120) {
            $sequence[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonthNoOverflow();
            $safetyCounter++;
        }

        return $sequence;
    }

    private function formatMonthLabel(string $monthKey): string
    {
        if (preg_match('/^\d{4}-\d{2}$/', $monthKey) !== 1) {
            return $monthKey;
        }

        $date = CarbonImmutable::createFromFormat('Y-m', $monthKey, $this->timezone());

        return $date->locale('id')->translatedFormat('M Y');
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    private function regionKeySql(): string
    {
        $siteTable = (new HeritageSite)->getTable();

        return "CASE WHEN {$siteTable}.province IS NULL OR TRIM({$siteTable}.province) = '' THEN ? ELSE {$siteTable}.province END";
    }

    /**
     * @param  array{period: string, start_date: ?string, end_date: ?string, province: ?string, category: ?string, status: ?string}  $filters
     * @return array<string, array{total: int, verified: int, pending: int, rejected: int}>
     */
    private function regionReportTotals(User $user, array $filters): array
    {
        $table = (new DamageReport)->getTable();
        $accepted = ReportStatus::values(ReportStatus::accepted());
        $acceptedPlaceholders = implode(',', array_fill(0, count($accepted), '?'));
        $pendingStatuses = ['submitted', ReportStatus::Pending->value];
        $pendingPlaceholders = implode(',', array_fill(0, count($pendingStatuses), '?'));

        $rows = $this->baseQuery($user, $filters)
            ->selectRaw($this->regionKeySql().' as region_key', [self::UNKNOWN_PROVINCE_KEY])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN {$table}.status IN ({$acceptedPlaceholders}) THEN 1 ELSE 0 END) as verified_count", $accepted)
            ->selectRaw("SUM(CASE WHEN {$table}.status IN ({$pendingPlaceholders}) THEN 1 ELSE 0 END) as pending_count", $pendingStatuses)
            ->selectRaw("SUM(CASE WHEN {$table}.status = ? THEN 1 ELSE 0 END) as rejected_count", [ReportStatus::Rejected->value])
            ->groupBy('region_key')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->region_key] = [
                'total' => (int) $row->total,
                'verified' => (int) $row->verified_count,
                'pending' => (int) $row->pending_count,
                'rejected' => (int) $row->rejected_count,
            ];
        }

        return $result;
    }

    /**
     * @param  array{province: ?string}  $filters
     * @return array<string, int>
     */
    private function siteCountsByRegion(User $user, array $filters): array
    {
        $siteTable = (new HeritageSite)->getTable();
        $query = DB::table($siteTable);

        $this->applyJurisdictionScope($query, $user, $filters['province'], $siteTable);

        return $query
            ->selectRaw($this->regionKeySql().' as region_key', [self::UNKNOWN_PROVINCE_KEY])
            ->selectRaw('COUNT(*) as total')
            ->groupBy('region_key')
            ->pluck('total', 'region_key')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * @param  array{period: string, start_date: ?string, end_date: ?string, province: ?string, category: ?string, status: ?string}  $filters
     * @return array<string, list<array{key: string, label: string, count: int}>>
     */
    private function regionCategoryBreakdowns(User $user, array $filters): array
    {
        $table = (new DamageReport)->getTable();

        $rows = $this->baseQuery($user, $filters)
            ->selectRaw($this->regionKeySql().' as region_key', [self::UNKNOWN_PROVINCE_KEY])
            ->selectRaw("COALESCE({$table}.category, ?) as category_key", [self::UNCATEGORIZED_KEY])
            ->selectRaw('COUNT(*) as total')
            ->groupBy('region_key', 'category_key')
            ->get();

        $byRegion = [];
        foreach ($rows as $row) {
            $byRegion[(string) $row->region_key][(string) $row->category_key] = (int) $row->total;
        }

        $orderedKeys = array_map(fn (DamageCategory $c): string => $c->value, DamageCategory::cases());
        $formatted = [];

        foreach ($byRegion as $regionKey => $counts) {
            $items = [];

            foreach ($orderedKeys as $key) {
                if (! isset($counts[$key])) {
                    continue;
                }

                $items[] = [
                    'key' => $key,
                    'label' => DamageCategory::from($key)->label(),
                    'count' => $counts[$key],
                ];
            }

            foreach ($counts as $key => $count) {
                if (in_array((string) $key, $orderedKeys, true)) {
                    continue;
                }

                $items[] = [
                    'key' => (string) $key,
                    'label' => $key === self::UNCATEGORIZED_KEY ? self::UNCATEGORIZED_LABEL : (string) $key,
                    'count' => $count,
                ];
            }

            $formatted[$regionKey] = $items;
        }

        return $formatted;
    }

    /**
     * @param  array{period: string, start_date: ?string, end_date: ?string, province: ?string, category: ?string, status: ?string}  $filters
     * @return array<string, list<array{key: string, label: string, count: int}>>
     */
    private function regionMonthlyBreakdowns(User $user, array $filters): array
    {
        $table = (new DamageReport)->getTable();
        $query = $this->baseQuery($user, $filters);
        $monthExpression = $this->monthBucketExpression($query);

        $rows = $query
            ->whereNotNull("{$table}.created_at")
            ->selectRaw($this->regionKeySql().' as region_key', [self::UNKNOWN_PROVINCE_KEY])
            ->selectRaw("{$monthExpression} as month_key")
            ->selectRaw('COUNT(*) as total')
            ->groupBy('region_key', 'month_key')
            ->orderBy('month_key')
            ->get();

        $formatted = [];
        foreach ($rows as $row) {
            $regionKey = (string) $row->region_key;
            $monthKey = (string) $row->month_key;

            $formatted[$regionKey][] = [
                'key' => $monthKey,
                'label' => $this->formatMonthLabel($monthKey),
                'count' => (int) $row->total,
            ];
        }

        return $formatted;
    }

    /**
     * @param  array{province: ?string}  $filters
     * @param  array<string, array{total: int, verified: int, pending: int, rejected: int}>  $reportTotals
     * @param  array<string, int>  $siteCounts
     * @return list<string>
     */
    private function resolveRelevantRegionKeys(User $user, array $filters, array $reportTotals, array $siteCounts): array
    {
        $requestedProvince = $filters['province'];

        if (! $user->hasGlobalStatisticsAccess()) {
            $allowed = $user->assignedProvinces();

            if ($allowed === []) {
                return [];
            }

            if (filled($requestedProvince)) {
                return in_array($requestedProvince, $allowed, true) ? [$requestedProvince] : [];
            }

            return $allowed;
        }

        if ($requestedProvince === self::UNKNOWN_PROVINCE_KEY) {
            $hasUnknown = isset($reportTotals[self::UNKNOWN_PROVINCE_KEY]) || isset($siteCounts[self::UNKNOWN_PROVINCE_KEY]);

            return $hasUnknown ? [self::UNKNOWN_PROVINCE_KEY] : [];
        }

        if (filled($requestedProvince)) {
            $exists = isset($reportTotals[$requestedProvince]) || isset($siteCounts[$requestedProvince]);

            return $exists ? [$requestedProvince] : [];
        }

        $keys = array_keys($siteCounts);
        $keys = array_values(array_filter(
            $keys,
            fn (string $key): bool => $key !== self::UNKNOWN_PROVINCE_KEY
        ));

        foreach (array_keys($reportTotals) as $reportKey) {
            if (! in_array($reportKey, $keys, true)) {
                $keys[] = $reportKey;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param  array{province: ?string}  $filters
     */
    private function buildRegionalEmptyMessage(User $user, array $filters): string
    {
        if (! $user->hasGlobalStatisticsAccess()) {
            if ($user->assignedProvinces() === []) {
                return 'Akun Agency Anda belum memiliki penugasan provinsi yurisdiksi.';
            }

            return 'Wilayah yang diminta tidak berada dalam yurisdiksi Anda atau tidak memiliki data.';
        }

        if (filled($filters['province'])) {
            return 'Wilayah yang dipilih belum memiliki situs terdata maupun laporan pada filter aktif.';
        }

        return 'Belum ada data wilayah maupun laporan yang tersedia untuk ditampilkan.';
    }

    /**
     * @throws AuthorizationException
     */
    private function assertAuthorizedUser(User $user): void
    {
        if (! $user->is_active || ! $user->hasAnyRole(['admin', 'superadmin', 'instansi'])) {
            throw new AuthorizationException('Pengguna tidak berhak mengakses statistik laporan.');
        }
    }
}
