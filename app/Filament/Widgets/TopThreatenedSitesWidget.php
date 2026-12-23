<?php

namespace App\Filament\Widgets;

use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Models\HeritageSite;
use App\Services\ReportStatisticsService;
use App\Services\ThreatenedSitesService;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;

class TopThreatenedSitesWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('view-report-statistics') ?? false;
    }

    public function updatedPageFilters(): void
    {
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        $user = auth()->user();
        $service = app(ThreatenedSitesService::class);
        $filters = ['province' => $this->pageFilters['province'] ?? null];

        $isAuthorized = $user !== null && $user->can('view-report-statistics');
        $unscoredCount = $isAuthorized ? $service->unscoredSitesCount($user, $filters) : 0;

        $heading = ($user && ! $user->hasGlobalStatisticsAccess())
            ? 'Situs Paling Terancam (Yurisdiksi Anda)'
            : 'Situs Paling Terancam (Semua Wilayah)';

        $description = 'Daftar situs diurutkan dari threat score tertinggi ke terendah sesuai cakupan akses dan filter wilayah.';
        if ($unscoredCount > 0) {
            $description .= " ({$unscoredCount} situs tanpa skor tidak ditampilkan sebagai situs terancam.)";
        }

        return $table
            ->query(function () use ($isAuthorized, $service, $user, $filters): Builder {
                if (! $isAuthorized) {
                    return HeritageSite::query()->whereRaw('1 = 0');
                }

                return $service->topSitesQuery($user, $filters);
            })
            ->heading($heading)
            ->description($description)
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Situs')
                    ->weight('semibold')
                    ->description(function (HeritageSite $record): string {
                        $typeLabel = SiteType::tryFrom((string) $record->type)?->label() ?? (string) $record->type;

                        return collect([$record->city, $typeLabel])->filter()->implode(' • ');
                    })
                    ->url(fn (HeritageSite $record): ?string => Route::has('sites.show') ? route('sites.show', $record) : null)
                    ->openUrlInNewTab(),

                TextColumn::make('province')
                    ->label('Provinsi')
                    ->formatStateUsing(
                        fn (?string $state): string => filled($state)
                            ? $state
                            : ReportStatisticsService::UNKNOWN_PROVINCE_LABEL
                    ),

                TextColumn::make('threat_score')
                    ->label('Threat Score')
                    ->badge()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 2, ',', '.'))
                    ->color(fn (HeritageSite $record): string => $this->statusColor($service->resolveStatus($record))),

                TextColumn::make('status')
                    ->label('Status Situs')
                    ->badge()
                    ->state(fn (HeritageSite $record): string => $service->resolveStatus($record)->label())
                    ->color(fn (HeritageSite $record): string => $this->statusColor($service->resolveStatus($record)))
                    ->description(fn (HeritageSite $record): string => $service->resolveStatus($record)->scoreRange()),

                TextColumn::make('score_updated_at')
                    ->label('Pembaruan Skor')
                    ->formatStateUsing(
                        fn ($state): string => filled($state)
                            ? CarbonImmutable::parse($state, (string) config('app.timezone', 'UTC'))
                                ->locale('id')
                                ->translatedFormat('d M Y, H:i')
                            : 'Belum tercatat'
                    )
                    ->placeholder('Belum tercatat'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status Situs')
                    ->options([
                        SiteStatus::Threatened->value => SiteStatus::Threatened->label().' (skor ≥ 15)',
                        SiteStatus::Watch->value => SiteStatus::Watch->label().' (5 ≤ skor < 15)',
                        SiteStatus::Safe->value => SiteStatus::Safe->label().' (skor < 5)',
                    ]),
            ])
            ->defaultPaginationPageOption(ThreatenedSitesService::DEFAULT_LIMIT)
            ->paginated([5, 10, 20])
            ->emptyStateHeading('Belum ada situs dengan threat score untuk ditampilkan')
            ->emptyStateDescription(
                $isAuthorized
                    ? $service->buildEmptyMessage($user, $unscoredCount)
                    : 'Anda tidak memiliki izin untuk melihat daftar ini.'
            )
            ->emptyStateIcon('heroicon-o-shield-check');
    }

    private function statusColor(SiteStatus $status): string
    {
        return match ($status) {
            SiteStatus::Threatened => 'danger',
            SiteStatus::Watch => 'warning',
            SiteStatus::Safe => 'success',
        };
    }
}
