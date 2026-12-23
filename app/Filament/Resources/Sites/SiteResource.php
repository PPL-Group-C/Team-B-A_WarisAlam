<?php

namespace App\Filament\Resources\Sites;

use App\Filament\Resources\Sites\Pages\CreateSite;
use App\Filament\Resources\Sites\Pages\EditSite;
use App\Filament\Resources\Sites\Pages\ListSites;
use App\Filament\Resources\Sites\Schemas\SiteForm;
use App\Filament\Resources\Sites\Tables\SitesTable;
use App\Models\HeritageSite;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/** PBI-07/08: admins manage the heritage sites, their photos and their place on the map. */
class SiteResource extends Resource
{
    protected static ?string $model = HeritageSite::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $modelLabel = 'situs';

    protected static ?string $pluralModelLabel = 'situs';

    protected static ?string $navigationLabel = 'Kelola Situs';

    protected static ?string $recordTitleAttribute = 'name';

    /** Every page of this resource checks this. */
    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /** Reports are evidence, so a site that has them stays (the database refuses it too). */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        if (! static::canViewAny()) {
            return Response::deny();
        }

        return match (true) {
            $record->reports()->exists() => Response::deny('Situs ini punya laporan kerusakan, jadi tidak bisa dihapus.'),
            $record->donations()->exists() => Response::deny('Situs ini punya catatan donasi, jadi tidak bisa dihapus.'),
            default => Response::allow(),
        };
    }

    public static function form(Schema $schema): Schema
    {
        return SiteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SitesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSites::route('/'),
            'create' => CreateSite::route('/create'),
            'edit' => EditSite::route('/{record}/edit'),
        ];
    }
}
