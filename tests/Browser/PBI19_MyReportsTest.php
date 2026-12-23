<?php

namespace Tests\Browser;

use App\Enums\ReportStatus;
use App\Models\User;
use App\Services\ReportStatusService;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\DuskTestCase;

/**
 * PBI #19 (my reports), PBI #20 (progress timeline) and PBI #21 (rejection reason).
 *
 * Run against a *_dusk database: php artisan dusk --filter=PBI19_MyReportsTest
 */
class PBI19_MyReportsTest extends DuskTestCase
{
    use ModerationTestData;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reporter = $this->userWithRole('warga', ['name' => 'Siti Pelapor']);
    }

    /** TC.MyReport.001 */
    public function test_list_shows_only_own_reports(): void
    {
        $this->pending(['user_id' => $this->reporter->id], 60, $this->site('Candi Milik Siti'));
        $this->pending([], 30, $this->site('Candi Milik Orang Lain'));

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/laporan')
            ->clickLink('Laporan Saya')
            ->waitForLocation('/laporan/saya')
            ->assertSee('Candi Milik Siti')
            ->assertDontSee('Candi Milik Orang Lain'));
    }

    /** TC.MyReport.002 */
    public function test_empty_list_offers_to_make_a_report(): void
    {
        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/laporan/saya')
            ->assertSee('Anda belum membuat laporan.')
            ->clickLink('Lapor kerusakan')
            ->waitForLocation('/laporan/baru'));
    }

    /** TC.MyReport.003 (negative) */
    public function test_guest_must_log_in_first(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/laporan/saya')->waitForLocation('/admin/login')->assertPathIs('/admin/login');
        });
    }

    /** TC.MyReport.004 */
    public function test_reporter_follows_the_progress(): void
    {
        $report = $this->pending(['user_id' => $this->reporter->id]);
        $statuses = app(ReportStatusService::class);
        $statuses->transition($report, ReportStatus::Verified, note: 'Catatan khusus instansi');
        $statuses->transition($report, ReportStatus::Forwarded);
        $statuses->transition($report, ReportStatus::InProgress, note: 'Tim sudah dijadwalkan');

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/laporan/saya')
            ->clickLink('Lihat Perkembangan')
            ->waitForText('Perkembangan Laporan')
            ->assertSee('Laporan dikirim')
            ->assertSee('Dalam Penanganan')
            ->assertSee('Tim sudah dijadwalkan')
            ->assertDontSee('Catatan khusus instansi'));
    }

    /** TC.MyReport.005 (negative) */
    public function test_other_citizen_does_not_see_the_progress(): void
    {
        $report = $this->report(['user_id' => $this->reporter->id, 'status' => 'verified']);

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->userWithRole('warga'))->visit("/laporan/{$report->id}")
            ->assertSee('Verifikasi Warga')
            ->assertDontSee('Perkembangan Laporan'));
    }

    /** TC.MyReport.006 */
    public function test_reporter_reads_the_rejection_reason(): void
    {
        $report = $this->pending(['user_id' => $this->reporter->id]);
        app(ReportStatusService::class)->transition($report, ReportStatus::Rejected, note: 'Catatan internal',
            attributes: ['rejection_reason' => 'Foto buram dan lokasi tidak terlihat.']);

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/laporan/saya')
            ->assertSee('Alasan ditolak: Foto buram dan lokasi tidak terlihat.')
            ->clickLink('Lihat Perkembangan')
            ->waitForText('Alasan penolakan')
            ->assertSee('Foto buram dan lokasi tidak terlihat.')
            ->assertDontSee('Catatan internal'));
    }

    /** TC.MyReport.007 (negative) */
    public function test_rejected_report_is_closed_for_other_citizens(): void
    {
        $report = $this->report(['user_id' => $this->reporter->id, 'status' => 'rejected', 'rejection_reason' => 'Foto buram sekali.']);

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->userWithRole('warga'))->visit("/laporan/{$report->id}")
            ->assertSee('Halaman tidak ditemukan')
            ->assertDontSee('Foto buram sekali.'));
    }
}
