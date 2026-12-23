<?php

namespace Tests\Browser;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\Browser\Pages\ModerationPage;
use Tests\DuskTestCase;

/**
 * PBI #22 (SCRUM-15): antrean laporan pending untuk moderator.
 * Test case di sheet: TC.Moderasi.001 – TC.Moderasi.007, ditambah TC.Moderasi.024 (revisi: urutan prioritas otomatis).
 *
 * Strategi pengujian (E2E, black-box):
 * - Partisi peran pengguna: moderator (boleh masuk) | warga biasa (403) | tamu belum login (403).
 * - Partisi status laporan: "Menunggu Verifikasi" tampil di antrean | status lain (Terverifikasi) tidak tampil.
 * - Partisi filter: kata kunci nama situs | kategori + tingkat kerusakan | Atur Ulang kembali ke semua laporan.
 * - Urutan: prioritas otomatis (default) | terlama lebih dahulu | tingkat kerusakan tertinggi;
 *   kondisi batas: dua laporan level 5 → yang lebih lama di atas; skor prioritas tepat di ambang 8 → Prioritas Tinggi.
 * - Partisi pelapor: biasa | anonim (nama tetap terlihat oleh moderator dengan badge "Anonim").
 * - Galeri foto: lightbox terbuka saat foto diklik dan tertutup saat "Tutup" diklik.
 *
 * Jalankan: php artisan dusk --filter=PBI22_ModerationQueueTest
 */
class PBI22_ModerationQueueTest extends DuskTestCase
{
    use ModerationTestData;

    /** TC.Moderasi.001 */
    public function test_moderator_sees_pending_queue(): void
    {
        $site = $this->site('Candi Borobudur');
        $oldest = $this->pending(['description' => 'Coretan cat semprot di relief sisi utara.'], 180, $site);
        $middle = $this->pending([], 120);
        $newest = $this->pending([], 30);
        $verified = $this->report(['status' => ReportStatus::Verified->value], 240);
        $this->photo($oldest);

        $this->browse(function (Browser $browser) use ($oldest, $middle, $newest, $verified) {
            $browser->loginAs($this->moderator)
                ->visit(new ModerationPage)
                ->assertPresent(ModerationPage::stat('menunggu-verifikasi'))
                ->assertPresent(ModerationPage::stat('terverifikasi-hari-ini'))
                ->assertPresent(ModerationPage::stat('laporan-duplikat'))
                ->assertPresent(ModerationPage::stat('rata-rata-waktu-tanggapan'))
                ->assertSeeIn('@queue-total', '3 Baru')
                ->assertMissing(ModerationPage::card($verified->id));

            $this->assertSame([$oldest->id, $middle->id, $newest->id], ModerationPage::queueIds($browser));

            $browser->assertPresent('[data-selected-report="'.$oldest->id.'"]')
                ->assertSeeIn('@detail', 'Candi Borobudur')
                ->assertSeeIn('@detail', 'Bukti Foto Lapangan (1 Foto)')
                ->assertSeeIn('@detail', 'Pemeriksaan Metadata Foto dan Lokasi')
                ->assertSeeIn('@credibility', 'Rekam Jejak Pelapor');
        });
    }

    /** TC.Moderasi.002 */
    public function test_search_and_filter_queue(): void
    {
        $prambanan = $this->site('Candi Prambanan');
        $borobudur = $this->site('Candi Borobudur');
        $vandal = $this->pending(['category' => DamageCategory::Vandalism, 'severity' => 3], 180, $prambanan);
        $waste = $this->pending(['category' => DamageCategory::Waste, 'severity' => 2], 120, $prambanan);
        $other = $this->pending(['category' => DamageCategory::Vandalism, 'severity' => 3], 60, $borobudur);

        $this->browse(function (Browser $browser) use ($vandal, $waste, $other) {
            $browser->loginAs($this->moderator)
                ->visit(new ModerationPage)
                ->assertSeeIn('@queue-total', '3');

            $browser->type('@search', 'Prambanan')
                ->waitForReload(fn (Browser $b) => $b->keys('@search', '{enter}'))
                ->assertPresent(ModerationPage::card($vandal->id))
                ->assertPresent(ModerationPage::card($waste->id))
                ->assertMissing(ModerationPage::card($other->id));

            $browser->filter(['category' => DamageCategory::Vandalism->value, 'severity' => '3']);
            $this->assertSame([$vandal->id], ModerationPage::queueIds($browser));

            // Atur Ulang → kembali ke semua laporan dengan urutan prioritas bawaan (skor L3 = 6, L2 = 4).
            $browser->waitForReload(fn (Browser $b) => $b->clickLink('Atur Ulang'))
                ->assertSeeIn('@queue-total', '3 Baru');
            $this->assertSame([$vandal->id, $other->id, $waste->id], ModerationPage::queueIds($browser));
        });
    }

    /** TC.Moderasi.003 */
    public function test_warga_cannot_open_moderation(): void
    {
        $this->pending();
        $warga = User::factory()->create(['name' => 'Budi Warga', 'email' => 'budi@warga.test']);

        $this->browse(function (Browser $browser) use ($warga) {
            $browser->loginAs($warga)
                ->visit('/moderasi')
                ->assertSee('Halaman ini tidak bisa dibuka')
                ->assertDontSee('Antrean Laporan Lapangan')
                ->assertMissing('[data-report-card]');
        });
    }

    /** TC.Moderasi.004 */
    public function test_guest_cannot_open_moderation(): void
    {
        $this->pending();

        $this->browse(function (Browser $browser) {
            $browser->logout()
                ->visit('/moderasi')
                ->assertSee('Halaman ini tidak bisa dibuka')
                ->assertDontSee('Antrean Laporan Lapangan')
                ->assertMissing('[data-report-card]');
        });
    }

    /** TC.Moderasi.005 */
    public function test_sort_queue_by_severity(): void
    {
        $l2 = $this->pending(['severity' => 2], 240);
        $l5a = $this->pending(['severity' => 5], 180);
        $l3 = $this->pending(['severity' => 3], 120);
        $l5b = $this->pending(['severity' => 5], 60);

        $this->browse(function (Browser $browser) use ($l2, $l5a, $l3, $l5b) {
            $browser->loginAs($this->moderator)
                ->visit(new ModerationPage)
                ->filter(['sort' => 'oldest'])
                ->assertSee('Urutan: Terlama lebih dahulu');
            $this->assertSame([$l2->id, $l5a->id, $l3->id, $l5b->id], ModerationPage::queueIds($browser));

            $browser->filter(['sort' => 'severity']);
            $browser->assertSee('Urutan: Tingkat kerusakan tertinggi');
            $this->assertSame([$l5a->id, $l5b->id, $l3->id, $l2->id], ModerationPage::queueIds($browser));
        });
    }

    /** TC.Moderasi.006 */
    public function test_anonymous_reporter_visible_to_moderator(): void
    {
        $this->pending([], 120);
        $reporter = User::factory()->create(['name' => 'Siti Rahma']);
        $anonymous = $this->pending(['user_id' => $reporter->id, 'is_anonymous' => true], 60);

        $this->browse(function (Browser $browser) use ($anonymous) {
            $card = ModerationPage::card($anonymous->id);

            $browser->loginAs($this->moderator)
                ->visit(new ModerationPage)
                ->assertSeeIn($card, 'Siti Rahma')
                ->assertSeeIn($card, 'Anonim');

            $browser->openReport($anonymous->id);
            $browser->assertSeeIn('@credibility', 'Siti Rahma')
                ->assertSeeIn('@credibility', 'Anonim');
        });
    }

    /** TC.Moderasi.007 */
    public function test_photo_lightbox_opens_and_closes(): void
    {
        $report = $this->pending();
        $this->photo($report, 'IMG_20261117_091500.JPG');
        $this->photo($report, 'IMG_20261117_091530.JPG');

        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->moderator)
                ->visit(new ModerationPage)
                ->assertSeeIn('@detail', 'Bukti Foto Lapangan (2 Foto)')
                ->assertMissing('@lightbox')
                ->click('button img[alt="Foto #1"]')
                ->waitFor('@lightbox')
                ->assertVisible('@lightbox img')
                ->assertAttributeContains('@lightbox img', 'src', '/storage/'.self::PHOTO_DIR.'/')
                ->screenshot('evidence/'.class_basename(static::class).'-'.$this->name().'-terbuka')
                ->press('Tutup')
                ->waitUntilMissing('@lightbox')
                ->assertVisible('@detail');
        });
    }

    /** TC.Moderasi.024 */
    public function test_queue_sorted_by_priority_automatically(): void
    {
        // Skor = tingkat kerusakan × 2 + konfirmasi (maks. 3) − bantahan (maks. 3) + lama menunggu (≥ 24 jam +1, ≥ 48 jam +2).
        $minor = $this->pending(['severity' => 1], 30);             // 2  → Rendah
        $oldMinor = $this->pending(['severity' => 2], 60 * 50);     // 6  → Sedang (menunggu > 48 jam)
        $critical = $this->pending(['severity' => 5], 10);          // 10 → Tinggi
        $confirmed = $this->pending(['severity' => 3], 20);         // 8  → Tinggi (tepat di ambang)
        $disputed = $this->pending(['severity' => 4], 15);          // 5  → Sedang
        $this->votes($confirmed, 2);
        $this->votes($disputed, 0, 3);

        $this->browse(function (Browser $browser) use ($minor, $oldMinor, $critical, $confirmed, $disputed) {
            $browser->loginAs($this->moderator)
                ->visit(new ModerationPage)
                ->assertSee('Urutan: Prioritas tertinggi (otomatis)');

            $this->assertSame(
                [$critical->id, $confirmed->id, $oldMinor->id, $disputed->id, $minor->id],
                ModerationPage::queueIds($browser),
            );

            $badge = fn ($report) => ModerationPage::card($report->id).' [data-testid="priority-badge"]';
            $browser->assertSeeIn($badge($critical), 'Prioritas Tinggi')
                ->assertSeeIn($badge($confirmed), 'Prioritas Tinggi')
                ->assertSeeIn($badge($oldMinor), 'Prioritas Sedang')
                ->assertSeeIn($badge($disputed), 'Prioritas Sedang')
                ->assertSeeIn($badge($minor), 'Prioritas Rendah')
                ->assertPresent('[data-selected-report="'.$critical->id.'"]');
        });
    }
}
