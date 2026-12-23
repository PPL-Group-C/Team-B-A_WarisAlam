<?php

namespace Tests\Feature;

use App\Filament\Resources\Sites\Pages\ListSites;
use App\Models\HeritageSite;
use App\Services\SiteCsvImporter;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** PBI-09 (FR-08): many sites at once from a CSV file. */
class SiteCsvImportTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private const HEADER = "name,registration_id,type,province,latitude,longitude,city\n";

    public function test_admin_imports_the_example_file(): void
    {
        $this->actingAs($this->userWithRole('admin', ['is_active' => true]));

        $this->upload(file_get_contents(public_path('contoh-impor-situs.csv')))
            ->assertHasNoErrors()->assertActionMounted('importResult')->assertMountedActionModalSee('situs tersimpan');

        $site = HeritageSite::firstWhere('registration_id', 'CONTOH-PLAOSAN');
        $this->assertSame('Kompleks candi Buddha di Klaten, dekat Prambanan.', $site->description);
        $this->assertSame('safe', $site->status);
        $this->get(route('sites.show', $site))->assertOk()->assertSee('Candi Plaosan');
        $this->assertSame(2, HeritageSite::count());
    }

    public function test_correct_rows_are_saved_and_wrong_rows_get_a_reason(): void
    {
        HeritageSiteFactory::new()->create(['registration_id' => 'SUDAH-ADA']);

        $result = $this->import(self::HEADER
            ."Situs Benar,A-1,cultural,Jawa Tengah,-7.7,110.4,Klaten\n"
            ."Situs Ganda,A-1,cultural,Jawa Tengah,-7.7,110.4,\n"
            ."\n"
            ."Situs Lama,SUDAH-ADA,cultural,Jawa Tengah,-7.7,110.4,\n"
            ."Terbalik,A-2,cultural,Jawa Tengah,110.4,-7.7,\n"
            .",A-3,kuno,Jateng,abc,,\n"
            ."Terlalu,A-4,cultural,Jawa Tengah,-7.7,110.4,Klaten,lebih\n"
            ."Situs Akhir,A-5,Cagar Alam,Bali,-8.4,115.1\n");

        $this->assertSame(2, $result['saved']);
        $this->assertSame([3, 5, 6, 7, 8], array_column($result['failed'], 'row')); // as numbered in a spreadsheet
        $this->assertSame(['Nomor registrasi ini sudah dipakai situs lain.'], $result['failed'][0]['reasons']);
        $this->assertSame(['Nomor registrasi ini sudah dipakai situs lain.'], $result['failed'][1]['reasons']);
        $this->assertCount(2, $result['failed'][2]['reasons']);
        $this->assertContains('Tipe harus cultural atau natural.', $result['failed'][3]['reasons']);
        $this->assertCount(5, $result['failed'][3]['reasons']);
        $this->assertSame('natural', HeritageSite::firstWhere('registration_id', 'A-5')->type);
        $this->assertSame(3, HeritageSite::count());
    }

    /** Excel on an Indonesian computer: BOM or Windows letters, ; between columns, decimal commas. */
    public function test_files_from_an_indonesian_excel_work(): void
    {
        $file = str_replace(',', ';', self::HEADER)."Candi é;B-1;cultural;Jawa Tengah;-7,7404;110,5046;Klaten\r\n";

        $this->assertSame(1, $this->import("\xEF\xBB\xBF".$file)['saved']);
        $this->assertSame(1, $this->import(mb_convert_encoding(str_replace('B-1', 'B-2', $file), 'Windows-1252', 'UTF-8'))['saved']);

        foreach (HeritageSite::all() as $site) {
            $this->assertSame('Candi é', $site->name);
            $this->assertEqualsWithDelta(-7.7404, (float) $site->latitude, 0.00001);
        }
    }

    public function test_unusable_files_save_nothing(): void
    {
        $row = "Situs %1\$d,C-%1\$d,cultural,Bali,-8.4,115.1,\n";
        $tooLong = self::HEADER.implode('', array_map(fn ($i) => sprintf($row, $i), range(1, SiteCsvImporter::MAX_ROWS + 1)));

        foreach (['', "nama,lokasi\nCandi,Klaten\n", $tooLong] as $file) {
            try {
                $this->import($file);
                $this->fail('This file must be refused.');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('heritage_sites', 0);
            }
        }

        $this->actingAs($this->userWithRole('admin', ['is_active' => true]));
        $this->upload("nama,lokasi\nCandi,Klaten\n")->assertHasFormErrors(['file'])->assertMountedActionModalSee('Kolom ini tidak ada di baris pertama');
    }

    public function test_only_admins_reach_the_import(): void
    {
        foreach (['moderator', 'instansi', 'warga'] as $role) {
            $this->actingAs($this->userWithRole($role, ['is_active' => true]));
            Livewire::test(ListSites::class)->assertForbidden();
        }
    }

    private function import(string $csv): array
    {
        return app(SiteCsvImporter::class)->import($csv);
    }

    private function upload(string $csv)
    {
        return Livewire::test(ListSites::class)
            ->callAction('import', ['file' => UploadedFile::fake()->createWithContent('situs.csv', $csv)]);
    }
}
