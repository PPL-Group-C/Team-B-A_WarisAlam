<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'pengguna';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /** Only a superadmin manages other admins; everyone here may edit their own account. */
    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $user?->isAdmin()
            && ($user->hasRole('superadmin') || $user->is($record) || ! $record->isAdmin());
    }

    /** Nobody deletes their own account, so there is always a superadmin left. The delete button checks this, not canDelete(). */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return match (true) {
            ! static::canEdit($record), auth()->user()->is($record) => Response::deny(),
            // The database would delete the reports together with the account.
            $record->reports()->exists() => Response::deny('Pengguna ini punya laporan kerusakan, jadi tidak bisa dihapus. Nonaktifkan akunnya saja.'),
            default => Response::allow(),
        };
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}