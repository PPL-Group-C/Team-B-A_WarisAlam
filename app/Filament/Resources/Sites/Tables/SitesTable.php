<?php

namespace App\Filament\Resources\Sites\Tables;

use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Models\HeritageSite;
use App\Support\Provinces;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SitesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Situs')->wrap()->sortable()
                    ->description(fn (HeritageSite $record) => $record->registration_id)
                    ->searchable(['name', 'registration_id', 'city']),
                TextColumn::make('type')->label('Tipe')
                    ->formatStateUsing(fn (string $state) => SiteType::tryFrom($state)?->label() ?? $state),
                TextColumn::make('province')->label('Provinsi')->placeholder('Belum diisi')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state) => SiteStatus::tryFrom($state)?->label() ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'threatened' => 'danger',
                        'watch' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('photos_count')->label('Foto')->counts('photos'),
                TextColumn::make('reports_count')->label('Laporan')->counts('reports'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipe')
                    ->options(collect(SiteType::cases())->mapWithKeys(fn (SiteType $t) => [$t->value => $t->label()])),
                SelectFilter::make('province')->label('Provinsi')->options(Provinces::options())->searchable(),
            ])
            ->recordActions([
                Action::make('open')->label('Lihat')->url(fn (HeritageSite $record) => route('sites.show', $record))->openUrlInNewTab(),
                EditAction::make()->label('Edit'),
            ]);
    }
}
