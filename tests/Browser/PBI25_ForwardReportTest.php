<?php

namespace Tests\Browser;

use App\Enums\ReportStatus;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\Browser\Pages\ModerationPage;
use Tests\DuskTestCase;

/**
 * PBI #25: laporan yang disetujui moderator diteruskan otomatis ke instansi
 * yang ditugaskan untuk provinsi situs laporan.
 * Test case di sheet: TC.Instansi.001 – TC.Instansi.003.
 *
 * Strategi pengujian (E2E, black-box):
 * - Partisi ketersediaan instansi: ada petugas aktif di provinsi situs (diteruskan otomatis)
 *   | tidak ada petugas (tetap Terverifikasi, dapat diteruskan ulang setelah petugas ditugaskan).
 * - Partisi data situs: provinsi terisi | provinsi kosong (tidak dapat diteruskan, alasan ditampilkan).
 * - Hasil diperiksa dari pesan sistem, status laporan, dan kotak penerusan di panel detail.
 *
 * Jalankan: php artisan dusk --filter=PBI25_ForwardReportTest
 */
class PBI25_ForwardReportTest extends DuskTestCase
{
    use ModerationTestData;

    private function approveFirst(Browser $browser, int $reportId): Browser
    {
        return $browser->loginAs($this->moderator)
            ->visit(new ModerationPage)
            ->assertPresent('[data-selected-report="'.$reportId.'"]')
            ->click('@approve')
            ->waitFor('@approve-modal')
            ->waitForReload(fn (Browser $b) => $b->press('Ya, Setujui'));
    }

    /** TC.Instansi.001 */
    public function test_approved_report_is_forwarded_automatically(): void
    {
        $site = $this->site('Candi Borobudur', ['province' => 'Jawa Tengah']);
        $report = $this->pending(['severity' => 4], 60, $site);
        $this->userWithRole('instansi', ['name' => 'Petugas BPK Jawa Tengah'], ['Jawa Tengah']);

        $this->browse(function (Browser $browser) use ($report) {
            $this->approveFirst($browser, $report->id)
                ->assertSeeIn('@flash', 'disetujui dan diteruskan ke instansi Provinsi Jawa Tengah');

            $browser->visit(new ModerationPage(['status' => 'all', 'report' => $report->id]))
                ->assertSeeIn('@detail', 'Status: Diteruskan')
                ->assertSeeIn('[data-testid="forwarding-info"]', 'Instansi Provinsi Jawa Tengah')
                ->assertSeeIn('@detail', 'Diteruskan ke instansi Provinsi Jawa Tengah (1 petugas).');
        });

        $report->refresh();
        $this->assertSame(ReportStatus::Forwarded->value, $report->status);
        $this->assertSame('Jawa Tengah', $report->forwarded_province);
    }

    /** TC.Instansi.002 */
    public function test_report_waits_until_agency_is_assigned(): void
    {
        $site = $this->site('Candi Prambanan', ['province' => 'DI Yogyakarta']);
        $report = $this->pending([], 60, $site);

        $this->browse(function (Browser $browser) use ($report) {
            $this->approveFirst($browser, $report->id)
                ->assertSeeIn('@flash', 'belum ada petugas instansi aktif untuk Provinsi DI Yogyakarta');

            $browser->visit(new ModerationPage(['status' => 'all', 'report' => $report->id]))
                ->assertSeeIn('@detail', 'Status: Terverifikasi')
                ->assertSeeIn('[data-testid="forwarding-pending"]', 'Belum Diteruskan ke Instansi');

            // Admin menugaskan petugas, lalu moderator meneruskan ulang.
            $this->userWithRole('instansi', ['name' => 'Petugas BPK DIY'], ['DI Yogyakarta']);

            $browser->refresh()
                ->waitForReload(fn (Browser $b) => $b->click('[data-action="forward"]'))
                ->assertSeeIn('@flash', 'telah diteruskan ke instansi Provinsi DI Yogyakarta')
                ->assertSeeIn('@detail', 'Status: Diteruskan')
                ->assertMissing('[data-action="forward"]');
        });

        $this->assertSame(ReportStatus::Forwarded->value, $report->fresh()->status);
    }

    /** TC.Instansi.003 */
    public function test_site_without_province_cannot_be_forwarded(): void
    {
        $site = $this->site('Situs Tanpa Provinsi', ['province' => null]);
        $report = $this->pending([], 60, $site);
        $this->userWithRole('instansi', [], ['Jawa Tengah']);

        $this->browse(function (Browser $browser) use ($report) {
            $this->approveFirst($browser, $report->id)
                ->assertSeeIn('@flash', 'provinsi situs belum diisi');

            $browser->visit(new ModerationPage(['status' => 'all', 'report' => $report->id]))
                ->assertSeeIn('[data-testid="forwarding-pending"]', 'provinsi situs belum diisi');
        });

        $this->assertSame(ReportStatus::Verified->value, $report->fresh()->status);
    }
}
