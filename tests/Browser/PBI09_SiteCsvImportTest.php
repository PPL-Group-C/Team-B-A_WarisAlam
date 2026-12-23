<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\DuskTestCase;

/**
 * PBI #09 (import sites from a CSV file).
 *
 * Run against a *_dusk database: php artisan dusk --filter=PBI09_SiteCsvImportTest
 */
class PBI09_SiteCsvImportTest extends DuskTestCase
{
    use ModerationTestData;

    private User $admin;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->userWithRole('admin', ['is_active' => true]);
        $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'impor-situs-dusk.csv';
    }

    protected function tearDown(): void
    {
        HeritageSite::doesntHave('reports')->get()->each->delete();
        @unlink($this->file);

        parent::tearDown();
    }

    public function test_correct_row_is_saved_and_wrong_row_is_explained(): void
    {
        $this->browse(function (Browser $browser) {
            $this->upload($browser, "name;registration_id;type;province;latitude;longitude\r\n"
                ."Candi Impor;IMP-1;cultural;Jawa Tengah;-7,7404;110,5046\r\n"
                ."Situs Salah;IMP-2;cultural;Jateng;-7,7;110,5\r\n")
                ->waitForText('1 situs tersimpan, 1 baris gagal.', 15)
                ->assertSee('Baris 3: Situs Salah')
                ->assertSee('Nama provinsi tidak dikenal');
        });

        $this->assertSame(['Candi Impor'], HeritageSite::pluck('name')->all());
    }

    /** Negative */
    public function test_file_with_other_columns_is_refused(): void
    {
        $this->browse(function (Browser $browser) {
            $this->upload($browser, "nama,lokasi\nCandi,Klaten\n")
                ->waitForText('Kolom ini tidak ada di baris pertama', 15);
        });

        $this->assertSame(0, HeritageSite::count());
    }

    private function upload(Browser $browser, string $csv): Browser
    {
        file_put_contents($this->file, $csv);

        return $browser->loginAs($this->admin)->visit('/admin/sites')
            ->waitForText('Impor CSV')->press('Impor CSV')
            ->waitForText('Impor situs dari CSV')
            ->waitUntil('!!document.querySelector(".filepond--browser")')
            ->attach('.filepond--browser', $this->file)
            ->waitFor('.filepond--item[data-filepond-item-state="processing-complete"]', 20)
            ->click('.fi-modal-window button[type="submit"]');
    }
}
