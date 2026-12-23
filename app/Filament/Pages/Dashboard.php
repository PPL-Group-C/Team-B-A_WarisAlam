<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\RegionalStatisticsWidget;
use App\Filament\Widgets\ReportsByCategoryChart;
use App\Filament\Widgets\ReportsByMonthChart;
use App\Filament\Widgets\ReportsByRegionChart;
use App\Filament\Widgets\ReportStatsOverviewWidget;
use App\Filament\Widgets\TopThreatenedSitesWidget;
use App\Services\ReportStatisticsService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm {
        mountHasFilters as protected traitMountHasFilters;
        updatedFilters as protected traitUpdatedFilters;
    }

    protected static string $routePath = '/statistik'; // "/" is RoleHome

    protected static ?string $navigationLabel = 'Dasbor Statistik';

    protected static ?string $title = 'Dasbor Statistik Laporan';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    public function mountHasFilters(): void
    {
        $this->traitMountHasFilters();
        $this->sanitizeProvinceFilter();
    }

    public function updatedFilters(): void
    {
        $this->sanitizeProvinceFilter();
        $this->traitUpdatedFilters();
    }

    private function sanitizeProvinceFilter(): void
    {
        $user = auth()->user();

        if (! $user || $user->hasGlobalStatisticsAccess()) {
            return;
        }

        $requestedProvince = $this->filters['province'] ?? null;

        if (filled($requestedProvince) && ! in_array($requestedProvince, $user->assignedProvinces(), true)) {
            $this->filters['province'] = null;
            $this->getFiltersForm()->fill($this->filters);
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Dasbor Statistik Laporan';
    }

    public function getSubheading(): string|Htmlable|null
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        if ($user->hasGlobalStatisticsAccess()) {
            return 'Cakupan akses: Seluruh wilayah Indonesia (Admin)';
        }

        $provinces = $user->assignedProvinces();

        if ($provinces === []) {
            return 'Cakupan Yurisdiksi Agency: Belum ada provinsi yang ditugaskan';
        }

        return 'Cakupan Yurisdiksi Agency: '.implode(', ', $provinces);
    }

    /**
     * @return int | array<string, ?int>
     */
    public function getColumns(): int|array
    {
        return [
            'md' => 2,
        ];
    }

    public function getWidgets(): array
    {
        return [
            ReportStatsOverviewWidget::class,
            ReportsByCategoryChart::class,
            ReportsByMonthChart::class,
            ReportsByRegionChart::class,
            RegionalStatisticsWidget::class,
            TopThreatenedSitesWidget::class,
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $service = app(ReportStatisticsService::class);
        $user = auth()->user();

        $provinceOptions = ($user && $user->can('view-report-statistics'))
            ? $service->provinceOptionsFor($user)
            : [];

        $provincePlaceholder = ($user && $user->hasGlobalStatisticsAccess())
            ? 'Semua Wilayah'
            : 'Semua Wilayah Yurisdiksi';

        return $schema->components([
            Section::make('Filter Grafik Laporan')
                ->description('Seluruh kartu ringkasan dan grafik menggunakan agregasi data aktual sesuai filter dan hak akses aktif.')
                ->schema([
                    Select::make('period')
                        ->label('Periode Waktu')
                        ->options($service->periodOptions())
                        ->default(ReportStatisticsService::PERIOD_12_MONTHS)
                        ->selectablePlaceholder(false)
                        ->live(),

                    DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->visible(fn (Get $get): bool => $get('period') === ReportStatisticsService::PERIOD_CUSTOM)
                        ->live(),

                    DatePicker::make('end_date')
                        ->label('Tanggal Selesai')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->visible(fn (Get $get): bool => $get('period') === ReportStatisticsService::PERIOD_CUSTOM)
                        ->live(),

                    Select::make('province')
                        ->label('Wilayah / Provinsi')
                        ->options($provinceOptions)
                        ->placeholder($provincePlaceholder)
                        ->searchable()
                        ->live(),

                    Select::make('category')
                        ->label('Kategori Kerusakan')
                        ->options($service->categoryOptions())
                        ->placeholder('Semua Kategori')
                        ->live(),

                    Select::make('status')
                        ->label('Status Laporan')
                        ->options($service->statusOptions())
                        ->placeholder('Semua Laporan Masuk')
                        ->live(),
                ])
                ->columns([
                    'md' => 2,
                    'xl' => 4,
                ])
                ->columnSpanFull(),
        ]);
    }
}
