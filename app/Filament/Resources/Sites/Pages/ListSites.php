<?php

namespace App\Filament\Resources\Sites\Pages;

use App\Filament\Resources\Sites\SiteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSites extends ListRecords
{
    protected static string $resource = SiteResource::class;

    protected static ?string $title = 'Kelola Situs';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah Situs')];
    }
}
