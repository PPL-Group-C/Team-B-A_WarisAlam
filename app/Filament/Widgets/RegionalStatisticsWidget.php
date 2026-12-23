<?php

namespace App\Filament\Widgets;

use App\Services\ReportStatisticsService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class RegionalStatisticsWidget extends Widget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.regional-statistics-widget';

    public string $reportPresenceFilter = 'all';

    public static function canView(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();

        if (! $user || ! $user->can('view-report-statistics')) {
            return [
                'isAuthorized' => false,
                'regions' => [],
                'allRegionsCount' => 0,
                'summary' => [
                    'total_reports' => 0,
                    'total_regions' => 0,
                    'regions_with_reports' => 0,
                    'regions_without_reports' => 0,
                    'unknown_province_reports' => 0,
                ],
                'scope' => [
                    'is_global' => false,
                    'allowed_provinces' => [],
                    'period_label' => '',
                    'active_province' => null,
                ],
                'emptyMessage' => 'Anda tidak memiliki izin untuk melihat statistik wilayah.',
            ];
        }

        $data = app(ReportStatisticsService::class)->regionalStatistics($user, $this->pageFilters ?? []);
        $allRegions = $data['regions'];

        $filteredRegions = match ($this->reportPresenceFilter) {
            'with_reports' => array_values(array_filter($allRegions, fn (array $r): bool => $r['has_reports'])),
            'without_reports' => array_values(array_filter($allRegions, fn (array $r): bool => ! $r['has_reports'])),
            default => $allRegions,
        };

        $emptyMessage = $data['empty_message'];
        if ($filteredRegions === [] && $allRegions !== []) {
            $emptyMessage = $this->reportPresenceFilter === 'with_reports'
                ? 'Tidak ada wilayah yang memiliki laporan pada filter aktif.'
                : 'Seluruh wilayah pada cakupan aktif sudah memiliki minimal 1 laporan.';
        }

        return [
            'isAuthorized' => true,
            'regions' => $filteredRegions,
            'allRegionsCount' => count($allRegions),
            'summary' => $data['summary'],
            'scope' => $data['scope'],
            'emptyMessage' => $emptyMessage,
        ];
    }
}
