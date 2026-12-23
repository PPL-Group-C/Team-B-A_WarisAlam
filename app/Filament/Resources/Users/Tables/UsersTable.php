<?php

namespace App\Filament\Resources\Users\Tables;

use App\Support\Reputation;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\EditAction;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Pengguna / Identitas')
                    ->formatStateUsing(function ($state, $record) {
                        $initials = collect(preg_split('/[^\pL]+/u', $state))
                            ->filter()
                            ->take(2)
                            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
                            ->implode('');

                        return new HtmlString(
                            '<div style="display:flex;align-items:center;gap:12px;">' .
                                '<span style="width:38px;height:38px;min-width:38px;border-radius:50%;background:#dff2e5;color:#075b43;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;">' .
                                    e($initials) .
                                '</span>' .
                                '<span style="display:flex;flex-direction:column;gap:3px;">' .
                                    '<strong style="font-weight:600;color:#243b32;">' . e($state) . '</strong>' .
                                    '<small style="color:#718078;">' . e($record->email) . '</small>' .
                                '</span>' .
                            '</div>'
                        );
                    })
                    ->searchable(['name', 'email'])
                    ->sortable(),

                TextColumn::make('roles.name')
                    ->label('Peran Otoritas')
                    ->badge()
                    ->separator(',')
                    ->placeholder('warga') // an account without a role is a citizen
                    ->color(fn ($state) => match (strtolower((string) $state)) {
                        'superadmin', 'admin' => 'danger',
                        'instansi' => 'info',
                        'moderator' => 'warning',
                        'warga' => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('provinces.province')
                    ->label('Yurisdiksi Wilayah')
                    ->badge()
                    ->separator(',')
                    ->placeholder('—'),

                TextColumn::make('reputation_points')
                    ->label('Poin Reputasi')
                    ->formatStateUsing(fn ($state): string => number_format(Reputation::score((int) $state)))
                    ->sortable(),

                TextColumn::make('is_active')
                    ->label('Status Akun')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Dinonaktifkan')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('is_active')
                    ->label('Status Akun')
                    ->options([
                        1 => 'Aktif',
                        0 => 'Dinonaktifkan',
                    ]),
            ])
            ->recordActions([
                EditAction::make()->label('Ubah'),
            ]);
    }
}