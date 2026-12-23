<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\DuskTestCase;

/**
 * PBI #07 (create, edit and delete sites) and PBI #08 (photos and coordinates).
 *
 * Run against a *_dusk database: php artisan dusk --filter=PBI07_SiteManagementTest
 */
class PBI07_SiteManagementTest extends DuskTestCase
{
    use ModerationTestData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->userWithRole('admin', ['is_active' => true]);
    }

    protected function tearDown(): void
    {
        // Through the model, so the uploaded photo files are removed as well.
        HeritageSite::doesntHave('reports')->get()->each->delete();

        parent::tearDown();
    }

    /** TC.Site.001 */
    public function test_admin_adds_a_site_with_map_coordinates_and_a_photo(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->admin)->visit('/admin/sites/create')
                ->waitFor('#site-map-picker .leaflet-tile-pane', 15);
            $this->fillIn($browser, 'name', 'Candi Sewu');
            $this->fillIn($browser, 'registration_id', 'CB-DUSK-001');
            $this->chooseProvince($browser, 'Jawa Tengah');

            // Still first, so the click does not land while the page is scrolling.
            $browser->scrollIntoView('#site-map-picker')->pause(1000)->click('#site-map-picker')
                ->waitUntil('document.querySelector(\'[id="form.latitude"]\').value !== ""')
                ->waitFor('#site-map-picker .leaflet-marker-icon');

            $browser->press('Tambah foto')
                ->waitUntil('!!document.querySelector(".filepond--browser")')
                ->attach('.filepond--browser', $this->file('candi.jpg'))
                ->waitFor('.filepond--item[data-filepond-item-state="processing-complete"]', 20)
                ->press('Buat')
                ->waitUntil('/\/admin\/sites\/\d+\/edit$/.test(location.pathname)', 20);

            $site = HeritageSite::sole();
            $browser->visit("/sites/{$site->id}")->assertSee('Candi Sewu')->assertSee('1 foto');
        });

        $site = HeritageSite::sole();
        // The click was in the middle of a map that is centred on Indonesia.
        $this->assertEqualsWithDelta(-2.5, (float) $site->latitude, 1);
        $this->assertEqualsWithDelta(118, (float) $site->longitude, 1);
    }

    /** TC.Site.002 (negative) */
    public function test_empty_form_is_not_saved(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->admin)->visit('/admin/sites/create')
                ->waitForText('Tambah Situs')
                ->press('Buat')
                ->pause(1500)
                ->assertPathIs('/admin/sites/create')
                ->assertScript('document.querySelector(\'[id="form.name"]\').validity.valueMissing || !!document.querySelector(".fi-fo-field-wrp-error-message")');
        });

        $this->assertDatabaseCount('heritage_sites', 0);
    }

    /** TC.Site.003 (negative) */
    public function test_swapped_coordinates_are_refused(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->admin)->visit('/admin/sites/create')->waitForText('Tambah Situs');
            $this->fillIn($browser, 'name', 'Candi Sewu');
            $this->fillIn($browser, 'registration_id', 'CB-DUSK-001');
            $this->chooseProvince($browser, 'Jawa Tengah');
            $this->fillIn($browser, 'latitude', '110.493');
            $this->fillIn($browser, 'longitude', '-7.744');
            $browser->press('Buat')
                ->pause(1500)
                ->assertPathIs('/admin/sites/create')
                ->assertScript('document.querySelector(\'[id="form.latitude"]\').validity.rangeOverflow || !!document.querySelector(".fi-fo-field-wrp-error-message")');
        });

        $this->assertDatabaseCount('heritage_sites', 0);
    }

    /** TC.Site.004 (negative) */
    public function test_file_that_is_not_a_photo_is_refused(): void
    {
        $site = $this->site('Candi Sewu', ['province' => 'Jawa Tengah']);

        $this->browse(function (Browser $browser) use ($site) {
            $browser->loginAs($this->admin)->visit("/admin/sites/{$site->id}/edit")
                ->waitForText('Simpan')
                ->press('Tambah foto')
                ->waitUntil('!!document.querySelector(".filepond--browser")')
                ->attach('.filepond--browser', $this->file('dokumen.pdf'))
                ->waitFor('.filepond--item[data-filepond-item-state="load-invalid"]', 15);
        });

        $this->assertDatabaseCount('site_photos', 0);
    }

    /** TC.Site.005 */
    public function test_admin_edits_a_site(): void
    {
        $site = $this->site('Candi Sewu', ['province' => 'Jawa Tengah']);

        $this->browse(function (Browser $browser) use ($site) {
            $browser->loginAs($this->admin)->visit("/admin/sites/{$site->id}/edit")->waitForText('Simpan');
            $this->fillIn($browser, 'name', 'Candi Sewu Klaten');
            $browser->press('Simpan')
                ->waitFor('.fi-no-notification', 15)
                ->visit('/admin/sites')
                ->waitForText('Candi Sewu Klaten');
        });

        $this->assertSame('Candi Sewu Klaten', $site->fresh()->name);
    }

    /** TC.Site.006 */
    public function test_admin_deletes_a_site_without_reports(): void
    {
        $site = $this->site('Situs Salah Input', ['province' => 'Jawa Tengah']);

        $this->browse(function (Browser $browser) use ($site) {
            $browser->loginAs($this->admin)->visit("/admin/sites/{$site->id}/edit")
                ->waitForText('Simpan')
                ->press('Hapus')
                ->waitForText('Hapus situs ini?')
                ->pause(400)
                ->click('.fi-modal-window .fi-color-danger[type="submit"]')
                ->waitForLocation('/admin/sites', 15)
                ->assertDontSee('Situs Salah Input');
        });

        $this->assertModelMissing($site);
    }

    /** TC.Site.007 (negative) */
    public function test_site_with_reports_cannot_be_deleted(): void
    {
        $site = $this->site('Candi Sewu', ['province' => 'Jawa Tengah']);
        $this->pending([], 60, $site);

        $this->browse(function (Browser $browser) use ($site) {
            $browser->loginAs($this->admin)->visit("/admin/sites/{$site->id}/edit")
                ->waitForText('Simpan')
                ->click('.fi-header .fi-color-danger')
                ->pause(1000)
                ->assertDontSee('Hapus situs ini?');
        });

        $this->assertModelExists($site);
    }

    /** TC.Site.008 (negative) */
    public function test_moderator_cannot_manage_sites(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->moderator)->visit('/admin/sites')
                ->assertSee('Halaman ini tidak bisa dibuka')
                ->assertDontSee('Tambah Situs');
        });
    }

    private function fillIn(Browser $browser, string $field, string $value): void
    {
        $browser->type("[id=\"form.{$field}\"]", $value);
    }

    private function chooseProvince(Browser $browser, string $province): void
    {
        $browser->click('[id="form.province"]')
            ->waitFor('.fi-select-input-search-ctn input')
            ->type('.fi-select-input-search-ctn input', $province)
            ->pause(1500)
            ->click('.fi-select-input-option')
            ->pause(300);
    }

    /** A small file in the temp folder: a real JPG, or plain text with another extension. */
    private function file(string $name): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dusk-'.$name;

        if (str_ends_with($name, '.jpg')) {
            imagejpeg(imagecreatetruecolor(400, 300), $path);
        } else {
            file_put_contents($path, '%PDF-1.4');
        }

        return $path;
    }
}
