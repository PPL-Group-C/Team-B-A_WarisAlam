<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use App\Support\Provinces;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Full Name')
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->label('Email Address')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),

                TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state)),

                Select::make('roles')
                    ->label('User Role')
                    ->relationship(
                        name: 'roles',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query, ?User $record) => $query->when(
                            ! auth()->user()->hasRole('superadmin') && ! auth()->user()->is($record),
                            fn (Builder $query) => $query->whereNotIn('name', ['superadmin', 'admin']),
                        ),
                    )
                    ->disabled(fn (?User $record): bool => auth()->user()->is($record))
                    ->multiple()
                    ->preload()
                    ->live()
                    ->required(),

                Select::make('assigned_provinces')
                    ->label('Assigned Provinces')
                    ->multiple()
                    ->options(Provinces::options())
                    ->searchable()
                    ->visible(function ($get): bool {
                        $roles = (array) ($get('roles') ?? []);
                        if (empty($roles)) {
                            return false;
                        }

                        $instansiId = \Spatie\Permission\Models\Role::where('name', 'instansi')->value('id');

                        return in_array($instansiId, array_map('intval', $roles), true)
                            || in_array('instansi', $roles, true);
                    }),

                Toggle::make('is_active')
                    ->label('Active Account')
                    ->default(true)
                    ->disabled(fn (?User $record): bool => auth()->user()->is($record))
                    ->required(),
            ]);
    }
}
