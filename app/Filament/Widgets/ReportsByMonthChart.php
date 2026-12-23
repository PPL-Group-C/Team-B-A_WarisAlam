<?php

namespace App\Filament\Widgets;

use App\Services\ReportStatisticsService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class ReportsByMonthChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;

    protected ?string $heading = 'Tren Laporan Bulanan';

    protected ?string $description = 'Jumlah laporan kerusakan per bulan kalender pada periode yang dipilih.';

    protected ?string $maxHeight = '320px';

    protected ?string $emptyStateHeading = 'Belum ada tren laporan bulanan';

    protected ?string $emptyStateDescription = 'Tidak ada laporan pada rentang waktu dan filter yang dipilih.';

    protected string|\BackedEnum|null $emptyStateIcon = 'heroicon-o-presentation-chart-line';

    public static function canView(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $user = auth()->user();

        if (! $user || ! $user->can('view-report-statistics')) {
            return [];
        }

        $result = app(ReportStatisticsService::class)->byMonth($user, $this->pageFilters ?? []);

        if ($result['total'] === 0) {
            return [];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Laporan Masuk',
                    'data' => $result['values'],
                    'borderColor' => '#05452b',
                    'backgroundColor' => 'rgba(5, 69, 43, 0.14)',
                    'pointBackgroundColor' => '#05452b',
                    'fill' => true,
                    'tension' => 0.3,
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
