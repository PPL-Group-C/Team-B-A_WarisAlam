<?php

namespace App\Filament\Widgets;

use App\Services\ReportStatisticsService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

class ReportsByRegionChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '360px';

    protected ?string $emptyStateHeading = 'Belum ada data laporan per wilayah';

    protected string|\BackedEnum|null $emptyStateIcon = 'heroicon-o-map-pin';

    public static function canView(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    public function getHeading(): string|Htmlable|null
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalStatisticsAccess()) {
            return 'Distribusi Laporan per Wilayah (Yurisdiksi Anda)';
        }

        return 'Distribusi Laporan per Wilayah (Semua Provinsi)';
    }

    public function getDescription(): string|Htmlable|null
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalStatisticsAccess()) {
            $provinces = $user->assignedProvinces();

            if ($provinces === []) {
                return 'Akun Agency Anda belum memiliki penugasan provinsi.';
            }

            return 'Menampilkan agregasi khusus provinsi yurisdiksi: '.implode(', ', $provinces).'.';
        }

        return 'Agregasi jumlah laporan per provinsi di seluruh wilayah sistem.';
    }

    public function getEmptyStateDescription(): string|Htmlable|null
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalStatisticsAccess() && $user->assignedProvinces() === []) {
            return 'Akun Agency Anda belum memiliki penugasan provinsi yurisdiksi. Hubungi Admin untuk penugasan wilayah.';
        }

        return 'Tidak ditemukan laporan pada wilayah dan filter periode saat ini.';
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

        $result = app(ReportStatisticsService::class)->byRegion($user, $this->pageFilters ?? []);

        if ($result['total'] === 0) {
            return [];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Jumlah Laporan',
                    'data' => $result['values'],
                    'backgroundColor' => '#047857',
                    'borderColor' => '#065f46',
                    'borderRadius' => 6,
                ],
            ],
            'labels' => $result['labels'],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
