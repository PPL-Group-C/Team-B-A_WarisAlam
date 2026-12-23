<?php

namespace App\Filament\Resources\Sites\Pages;

use App\Filament\Resources\Sites\SiteResource;
use App\Services\SiteCsvImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ListSites extends ListRecords
{
    protected static string $resource = SiteResource::class;

    protected static ?string $title = 'Kelola Situs';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Impor CSV')->color('gray')
                ->modalHeading('Impor situs dari CSV')
                ->modalDescription('Baris yang benar langsung tersimpan. Baris yang salah ditampilkan beserta alasannya.')
                ->modalSubmitActionLabel('Impor')
                ->schema([
                    FileUpload::make('file')->label('Berkas CSV')->required()->storeFiles(false)->maxSize(2048)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->helperText('Maksimal '.SiteCsvImporter::MAX_ROWS.' baris dan 2 MB.')
                        ->hintAction(Action::make('example')->label('Unduh contoh')->url(asset('contoh-impor-situs.csv'))
                            ->extraAttributes(['download' => 'contoh-impor-situs.csv'])),
                ])
                ->action(function (array $data, SiteCsvImporter $importer) {
                    try {
                        $result = $importer->import($data['file']->get());
                    } catch (InvalidArgumentException $e) {
                        throw ValidationException::withMessages(['mountedActions.0.data.file' => $e->getMessage()]);
                    }

                    $this->replaceMountedAction('importResult', $result);
                }),
            CreateAction::make()->label('Tambah Situs'),
        ];
    }

    public function importResultAction(): Action
    {
        return Action::make('importResult')
            ->modalHeading('Hasil impor')
            ->modalContent(fn (array $arguments) => view('filament.resources.sites.import-result', $arguments))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }
}
