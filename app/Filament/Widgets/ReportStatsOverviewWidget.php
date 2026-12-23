<?php

namespace App\Filament\Widgets;

use App\Services\ReportStatisticsService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ReportStatsOverviewWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    protected function getStats(): array
    {
        $user = auth()->user();

        if (! $user || ! $user->can('view-report-statistics')) {
            return [];
        }

        $summary = app(ReportStatisticsService::class)->summary($user, $this->pageFilters ?? []);
        $scope = $summary['scope'];

        $topCategoryValue = $summary['top_category']['label'] ?? 'Belum ada data';
        $topCategoryDesc = $summary['top_category']['count'] > 0
            ? $summary['top_category']['count'].' laporan pada kategori ini'
            : 'Tidak ada laporan pada filter aktif';

        $jurisdictionDesc = $scope['is_global']
            ? 'Akses penuh seluruh provinsi'
            : ($scope['allowed_provinces'] === []
                ? 'Belum ada provinsi ditugaskan'
                : 'Yurisdiksi: '.implode(', ', $scope['allowed_provinces']));

        return [
            Stat::make('Total Laporan', number_format($summary['total_reports'], 0, ',', '.'))
                ->description('Periode: '.$scope['period_label'])
                ->icon('heroicon-o-document-text')
                ->color('success'),

            Stat::make('Kategori Tertinggi', $topCategoryValue)
                ->description($topCategoryDesc)
                ->icon('heroicon-o-tag')
                ->color('warning'),

            Stat::make('Wilayah Terdampak', (string) $summary['regions_count'].' Provinsi')
                ->description($jurisdictionDesc)
                ->icon('heroicon-o-map-pin')
                ->color('primary'),
        ];
    }
}
