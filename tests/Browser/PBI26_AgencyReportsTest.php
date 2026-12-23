<?php

namespace Tests\Browser;

use App\Enums\DamageCategory;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\Browser\Pages\AgencyPage;
use Tests\DuskTestCase;

/**
 * PBI #26: petugas instansi melihat dan memfilter laporan di wilayahnya
 * agar dapat memprioritaskan tindak lanjut.
 * Test case di sheet: TC.Instansi.004 – TC.Instansi.007.
 *
 * Strategi pengujian (E2E, black-box):
 * - Partisi wilayah: laporan provinsi tugas (tampil) | provinsi lain (tidak tampil, tidak dapat dibuka lewat URL).
 * - Partisi peran: petugas instansi (boleh) | moderator (403) | petugas tanpa wilayah (pemberitahuan).
 * - Partisi filter: status (perlu tindak lanjut | selesai) | kategori | kata kunci nama situs | Atur Ulang.
 * - Urutan bawaan: prioritas otomatis; kondisi batas: Level 5 baru (skor 10) di atas Level 1 yang lebih lama.
 *
 * Jalankan: php artisan dusk --filter=PBI26_AgencyReportsTest
 */
class PBI26_AgencyReportsTest extends DuskTestCase
{
    use ModerationTestData;

    private function officer(array $provinces = ['Jawa Tengah']): User
    {
        return $this->userWithRole('instansi', ['name' => 'Dewi Petugas BPK'], $provinces);
    }

    /** TC.Instansi.004 */
    public function test_officer_sees_only_reports_in_their_region_by_priority(): void
    {
        $officer = $this->officer();
        $minor = $this->forwardedTo('Jawa Tengah', ['severity' => 1], 180, 'Candi Mendut');
        $critical = $this->forwardedTo('Jawa Tengah', ['severity' => 5], 30, 'Candi Borobudur');
        $other = $this->forwardedTo('Bali', ['severity' => 5], 30, 'Pura Besakih');

        $this->browse(function (Browser $browser) use ($officer, $minor, $critical, $other) {
            $browser->loginAs($officer)
                ->visit(new AgencyPage)
                ->assertSeeIn('@region', 'Wilayah: Jawa Tengah')
                ->assertSee('Petugas Instansi')
                ->assertSeeIn('@total', '2')
                ->assertSeeIn(AgencyPage::stat('baru-diteruskan'), '2')
                ->assertSeeIn(AgencyPage::stat('prioritas-tinggi'), '1')
                ->assertMissing(AgencyPage::card($other->id))
                ->assertDontSee('Pura Besakih');

            $this->assertSame([$critical->id, $minor->id], AgencyPage::listIds($browser));

            $browser->assertSeeIn(AgencyPage::card($critical->id), 'Prioritas Tinggi')
                ->assertSeeIn(AgencyPage::card($minor->id), 'Prioritas Rendah')
                ->assertPresent('[data-agency-report="'.$critical->id.'"]');
        });
    }

    /** TC.Instansi.005 */
    public function test_officer_filters_reports(): void
    {
        $officer = $this->officer();
        $vandal = $this->forwardedTo('Jawa Tengah', ['category' => DamageCategory::Vandalism], 120, 'Candi Borobudur');
        $waste = $this->forwardedTo('Jawa Tengah', ['category' => DamageCategory::Waste], 90, 'Candi Mendut');
        $done = $this->forwardedTo('Jawa Tengah', [], 60, 'Candi Pawon', 'resolved');

        $this->browse(function (Browser $browser) use ($officer, $vandal, $waste, $done) {
            $browser->loginAs($officer)->visit(new AgencyPage);
            $this->assertEqualsCanonicalizing([$vandal->id, $waste->id], AgencyPage::listIds($browser));

            $browser->filter(['category' => DamageCategory::Waste->value]);
            $this->assertSame([$waste->id], AgencyPage::listIds($browser));

            $browser->filter(['category' => '', 'q' => 'Borobudur']);
            $this->assertSame([$vandal->id], AgencyPage::listIds($browser));

            $browser->filter(['q' => '', 'status' => 'resolved']);
            $this->assertSame([$done->id], AgencyPage::listIds($browser));
            $browser->assertSeeIn(AgencyPage::card($done->id), 'Selesai');

            $browser->filter(['status' => 'in_progress']);
            $browser->assertVisible('@empty')
                ->assertSeeIn('@empty', 'Tidak ada laporan yang sesuai dengan filter ini.');

            $browser->waitForReload(fn (Browser $b) => $b->clickLink('Atur Ulang'));
            $this->assertEqualsCanonicalizing([$vandal->id, $waste->id], AgencyPage::listIds($browser));
        });
    }

    /** TC.Instansi.006 */
    public function test_officer_opens_report_detail(): void
    {
        $officer = $this->officer();
        $first = $this->forwardedTo('Jawa Tengah', ['severity' => 5], 30, 'Candi Borobudur');
        $report = $this->forwardedTo('Jawa Tengah', [
            'severity' => 2,
            'description' => 'Sampah plastik menumpuk di pelataran barat.',
            'moderator_note' => 'Mohon dikoordinasikan dengan pengelola kawasan.',
        ], 90, 'Candi Mendut');
        $this->photo($report);
        $other = $this->forwardedTo('Bali', [], 30, 'Pura Besakih');

        $this->browse(function (Browser $browser) use ($officer, $first, $report, $other) {
            $browser->loginAs($officer)
                ->visit(new AgencyPage)
                ->assertPresent('[data-agency-report="'.$first->id.'"]')
                ->openReport($report->id);

            $browser->assertSeeIn('@detail', 'Candi Mendut')
                ->assertSeeIn('@detail', 'Status: Diteruskan')
                ->assertSeeIn('@detail', 'Sampah plastik menumpuk di pelataran barat.')
                ->assertSeeIn('[data-testid="moderator-note"]', 'Mohon dikoordinasikan dengan pengelola kawasan.')
                ->assertSeeIn('@detail', 'Bukti Foto Lapangan (1 Foto)')
                ->click('button img[alt="Foto #1"]')
                ->waitFor('@lightbox')
                ->press('Tutup')
                ->waitUntilMissing('@lightbox');

            // Laporan provinsi lain tidak dapat dibuka langsung lewat URL (halaman 404).
            $browser->visit('/instansi?report='.$other->id)
                ->assertSee('Halaman tidak ditemukan');
        });
    }

    /** TC.Instansi.007 */
    public function test_access_depends_on_role_and_region(): void
    {
        $this->forwardedTo('Jawa Tengah');
        $noRegion = $this->userWithRole('instansi', ['name' => 'Petugas Baru'], []);

        $this->browse(function (Browser $browser) use ($noRegion) {
            $browser->loginAs($noRegion)
                ->visit(new AgencyPage)
                ->assertSeeIn('@region', 'Wilayah: Belum ditetapkan')
                ->assertSeeIn('@no-region', 'Akun Anda belum ditetapkan ke provinsi mana pun')
                ->assertSeeIn('@total', '0');

            $browser->loginAs($this->moderator)
                ->visit('/instansi')
                ->assertSee('Halaman ini tidak bisa dibuka');
        });
    }
}
