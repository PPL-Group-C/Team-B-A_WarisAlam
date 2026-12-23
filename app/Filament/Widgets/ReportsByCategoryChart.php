<?php

namespace App\Filament\Widgets;

use App\Services\ReportStatisticsService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class ReportsByCategoryChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    protected ?string $heading = 'Laporan Berdasarkan Kategori';

    protected ?string $description = 'Distribusi jumlah laporan kerusakan menurut kategori ancaman.';

    protected ?string $maxHeight = '320px';

    protected ?string $emptyStateHeading = 'Belum ada data laporan untuk kategori';

    protected ?string $emptyStateDescription = 'Tidak ditemukan laporan yang sesuai dengan filter periode atau cakupan wilayah saat ini.';

    protected string|\BackedEnum|null $emptyStateIcon = 'heroicon-o-chart-bar';

    public static function canView(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $user = auth()->user();

        if (! $user || ! $user->can('view-report-statistics')) {
            return [];
        }

        $result = app(ReportStatisticsService::class)->byCategory($user, $this->pageFilters ?? []);

        if ($result['total'] === 0) {
            return [];
        }

        $palette = [
            '#05452b',
            '#0d9488',
            '#d97706',
            '#15803d',
            '#0284c7',
            '#64748b',
            '#9333ea',
        ];

        $colors = [];
        foreach (array_keys($result['labels']) as $index) {
            $colors[] = $palette[$index % count($palette)];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Jumlah Laporan',
                    'data' => $result['values'],
                    'backgroundColor' => $colors,
                    'borderColor' => $colors,
                    'borderRadius' => 6,
                ],
            ],
            'labels' => $result['labels'],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
