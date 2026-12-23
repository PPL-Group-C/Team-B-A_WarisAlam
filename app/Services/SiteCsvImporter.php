<?php

namespace App\Services;

use App\Enums\SiteType;
use App\Models\HeritageSite;
use App\Support\Provinces;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** PBI-09 (FR-08): saves the correct rows of a CSV file and tells per wrong row what is wrong. */
class SiteCsvImporter
{
    // shortcut: runs while the admin waits, move it to the queue when files need more rows.
    public const MAX_ROWS = 1000;

    private const REQUIRED = ['name', 'registration_id', 'type', 'province', 'latitude', 'longitude'];

    private const OPTIONAL = ['category', 'city', 'heritage_note', 'description', 'history'];

    private const LABELS = [
        'name' => 'nama situs', 'registration_id' => 'nomor registrasi', 'type' => 'tipe', 'province' => 'provinsi',
        'latitude' => 'latitude', 'longitude' => 'longitude', 'category' => 'kategori', 'city' => 'kabupaten/kota',
        'heritage_note' => 'keterangan singkat', 'description' => 'deskripsi', 'history' => 'sejarah',
    ];

    /**
     * @return array{saved: int, failed: list<array{row: int, name: string, reasons: list<string>}>}
     *
     * @throws InvalidArgumentException when the file as a whole cannot be used; nothing is saved then
     */
    public function import(string $csv): array
    {
        [$header, $rows] = $this->read($csv);

        if ($missing = array_diff(self::REQUIRED, $header)) {
            throw new InvalidArgumentException('Kolom ini tidak ada di baris pertama: '.implode(', ', $missing).'. Pakai contoh berkas yang disediakan.');
        }

        return DB::transaction(function () use ($header, $rows) {
            $result = ['saved' => 0, 'failed' => []];

            foreach ($rows as $number => $cells) {
                [$data, $reasons] = $this->check($header, $cells);

                if ($reasons === []) {
                    HeritageSite::create($data);
                    $result['saved']++;
                } else {
                    $result['failed'][] = ['row' => $number, 'name' => (string) ($data['name'] ?? ''), 'reasons' => $reasons];
                }
            }

            return $result;
        });
    }

    /** @return array{0: list<string>, 1: array<int, list<string|null>>} rows are keyed by their number in the spreadsheet */
    private function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252'); // what Excel writes for plain "CSV"
        }

        // Excel uses ; between columns when the computer is set to Indonesian.
        $firstLine = strtok($csv, "\r\n") ?: '';
        $separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $file = fopen('php://temp', 'r+');
        fwrite($file, $csv);
        rewind($file);

        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), fgetcsv($file, null, $separator, '"', '') ?: []);
        $rows = [];

        for ($number = 2; ($cells = fgetcsv($file, null, $separator, '"', '')) !== false; $number++) {
            if (trim(implode('', $cells)) === '') {
                continue;
            }
            if (count($rows) === self::MAX_ROWS) {
                throw new InvalidArgumentException('Maksimal '.self::MAX_ROWS.' baris per berkas. Bagi berkasnya lalu impor satu per satu.');
            }
            $rows[$number] = $cells;
        }
        fclose($file);

        return [$header, $rows];
    }

    /** @return array{0: array<string, string|null>, 1: list<string>} the values and what is wrong with them */
    private function check(array $header, array $cells): array
    {
        if (count($cells) > count($header)) {
            return [[], ['Jumlah kolom lebih banyak dari judulnya. Beri tanda kutip pada teks yang memuat pemisah kolom.']];
        }

        $row = array_combine($header, array_pad($cells, count($header), null));
        $data = [];
        foreach ([...self::REQUIRED, ...self::OPTIONAL] as $column) {
            $value = trim((string) ($row[$column] ?? ''));
            $data[$column] = $value === '' ? null : $value;
        }

        $data['type'] = match (strtolower((string) $data['type'])) {
            'cagar budaya' => SiteType::Cultural->value,
            'cagar alam' => SiteType::Natural->value,
            default => $data['type'],
        };
        foreach (['latitude', 'longitude'] as $column) {
            $data[$column] = preg_replace('/^(-?\d+),(\d+)$/', '$1.$2', (string) $data[$column]) ?: null;
        }

        // The same limits as SiteForm.
        $validator = Validator::make($data, [
            'name' => ['required', 'max:255'],
            'registration_id' => ['required', 'max:255', Rule::unique(HeritageSite::class)],
            'type' => ['required', Rule::enum(SiteType::class)],
            'province' => ['required', Rule::in(Provinces::options())],
            'latitude' => ['required', 'numeric', 'between:-11.5,6.5'],
            'longitude' => ['required', 'numeric', 'between:94.5,141.5'],
            'category' => ['nullable', 'max:100'],
            'city' => ['nullable', 'max:100'],
            'heritage_note' => ['nullable', 'max:255'],
            'description' => ['nullable', 'max:1000'],
            'history' => ['nullable', 'max:10000'],
        ], [
            'registration_id.unique' => 'Nomor registrasi ini sudah dipakai situs lain.',
            'type' => 'Tipe harus cultural atau natural.',
            'province.in' => 'Nama provinsi tidak dikenal. Contoh penulisan: Jawa Tengah.',
        ], self::LABELS);

        return [$data, $validator->errors()->all()];
    }
}
