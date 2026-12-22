<?php

namespace App\Filament\Resources\Sites\Schemas;

use App\Enums\SiteType;
use App\Models\HeritageSite;
use App\Support\Provinces;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class SiteForm
{
    // shortcut: 2 MB is PHP's default upload_max_filesize, raise both together when bigger photos are needed.
    private const MAX_PHOTO_KB = 2048;

    /** Status and threat score are missing on purpose: they are calculated from the reports. */
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Data Situs')->columns(2)->schema([
                TextInput::make('name')->label('Nama situs')->required()->maxLength(255),
                TextInput::make('registration_id')->label('Nomor registrasi')->required()->unique(ignoreRecord: true)->maxLength(255),
                Select::make('type')->label('Tipe')->required()->selectablePlaceholder(false)
                    ->options(collect(SiteType::cases())->mapWithKeys(fn (SiteType $t) => [$t->value => $t->label()]))
                    ->default(SiteType::Cultural->value),
                TextInput::make('category')->label('Kategori')->maxLength(100)
                    ->datalist(fn () => HeritageSite::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')),
                TextInput::make('heritage_note')->label('Keterangan singkat')->maxLength(255)
                    ->helperText('Tampil di bawah nama situs pada form laporan.')->columnSpanFull(),
            ]),

            Section::make('Lokasi')->columns(2)->schema([
                Select::make('province')->label('Provinsi')->options(Provinces::options())->searchable()->required()
                    ->helperText('Menentukan petugas BPK/BKSDA yang menerima laporan situs ini.'),
                TextInput::make('city')->label('Kabupaten/Kota')->maxLength(100),
                View::make('filament.resources.sites.map-picker')->columnSpanFull(),
                // The limits are the outer edges of Indonesia, so swapped numbers are refused.
                TextInput::make('latitude')->label('Lintang (latitude)')->required()->numeric()->minValue(-11.5)->maxValue(6.5),
                TextInput::make('longitude')->label('Bujur (longitude)')->required()->numeric()->minValue(94.5)->maxValue(141.5),
            ]),

            Section::make('Isi Halaman Situs')->schema([
                Textarea::make('description')->label('Deskripsi')->rows(3)->maxLength(1000),
                Textarea::make('history')->label('Sejarah')->rows(8)->maxLength(10000)
                    ->helperText('Beri satu baris kosong untuk memulai paragraf baru.'),
                Repeater::make('facts')->label('Fakta situs')->columns(2)->defaultItems(0)->addActionLabel('Tambah fakta')->schema([
                    TextInput::make('label')->label('Judul')->placeholder('Periode')->required()->maxLength(100),
                    TextInput::make('value')->label('Isi')->placeholder('Abad ke-9 M')->required()->maxLength(255),
                ]),
            ]),

            Section::make('Foto')->schema([
                Repeater::make('photos')->hiddenLabel()->relationship()->orderColumn('sort_order')
                    ->columns(2)->defaultItems(0)->maxItems(10)->addActionLabel('Tambah foto')->schema([
                        FileUpload::make('path')->label('Foto')->required()->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->disk('public')->directory('sites')->maxSize(self::MAX_PHOTO_KB)
                            ->helperText('JPG, PNG, atau WebP, maksimal 2 MB. Foto pertama tampil paling besar.')
                            ->columnSpanFull(),
                        TextInput::make('caption')->label('Keterangan')->maxLength(255),
                        TextInput::make('credit')->label('Sumber foto')->maxLength(255),
                    ]),
            ]),
        ]);
    }
}
