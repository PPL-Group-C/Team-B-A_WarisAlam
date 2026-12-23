<?php

namespace Tests\Browser;

use App\Enums\ReportStatus;
use App\Models\SiteAdoption;
use App\Models\User;
use App\Services\ReportStatusService;
use App\Services\ThreatScoreService;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\Browser\Pages\ModerationPage;
use Tests\DuskTestCase;

/**
 * PBI #34 (in-app notifications) and PBI #36 (adopted site gets worse).
 * PBI #35 (email) has no page of its own: see Tests\Feature\NotificationTest.
 *
 * Run against a *_dusk database: php artisan dusk --filter=PBI34_NotificationTest
 */
class PBI34_NotificationTest extends DuskTestCase
{
    use ModerationTestData;

    private const BELL = 'a[aria-label^="Notifikasi"]';

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reporter = $this->userWithRole('warga', ['name' => 'Siti Pelapor']);
    }

    /** TC.Notification.001 */
    public function test_reporter_is_notified_after_the_moderator_approves(): void
    {
        $report = $this->pending(['user_id' => $this->reporter->id], 60, $this->site('Candi Sewu'));

        $this->browse(function (Browser $browser) use ($report) {
            $browser->loginAs($this->moderator)->visit(new ModerationPage)
                ->click('@approve')->waitFor('@approve-modal')
                ->waitForReload(fn (Browser $b) => $b->press('Ya, Setujui'));

            $browser->loginAs($this->reporter)->visit('/laporan')
                ->assertSeeIn('[data-testid="unread-count"]', '1')
                ->click(self::BELL)
                ->waitForLocation('/notifikasi')
                ->assertSee('Laporan disetujui: Candi Sewu')
                ->assertSee('Baru')
                ->assertMissing('[data-testid="unread-count"]')
                ->clickLink('Laporan disetujui: Candi Sewu')
                ->waitForLocation("/laporan/{$report->id}")
                ->assertSee('Perkembangan Laporan');
        });
    }

    /** TC.Notification.002 */
    public function test_rejection_notification_has_the_reason(): void
    {
        $report = $this->pending(['user_id' => $this->reporter->id]);
        app(ReportStatusService::class)->transition($report, ReportStatus::Rejected, note: 'Catatan internal',
            attributes: ['rejection_reason' => 'Foto buram dan lokasi tidak terlihat.']);

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/notifikasi')
            ->assertSee('Laporan ditolak')
            ->assertSee('Alasan: Foto buram dan lokasi tidak terlihat.')
            ->assertDontSee('Catatan internal'));
    }

    /** TC.Notification.003 (negative) */
    public function test_other_citizen_gets_nothing(): void
    {
        $report = $this->pending(['user_id' => $this->reporter->id]);
        app(ReportStatusService::class)->transition($report, ReportStatus::Verified);

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->userWithRole('warga'))->visit('/notifikasi')
            ->assertMissing('[data-testid="unread-count"]')
            ->assertSee('Belum ada notifikasi.')
            ->assertDontSee('Laporan disetujui'));
    }

    /** TC.Notification.004 (negative) */
    public function test_guest_has_no_bell_and_must_log_in(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/laporan')->assertMissing(self::BELL)
                ->visit('/notifikasi')->waitForLocation('/admin/login')->assertPathIs('/admin/login');
        });
    }

    /** TC.Notification.005 */
    public function test_adopter_is_notified_when_the_site_becomes_watch(): void
    {
        $site = $this->site('Candi Sewu');
        SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $this->reporter->id]);
        $this->report(['status' => 'verified', 'severity' => 5], 1, $site);
        $this->report(['status' => 'verified', 'severity' => 5], 1, $site);
        app(ThreatScoreService::class)->recalculateAll();

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/notifikasi')
            ->assertSee('Situs adopsi Anda kini Waspada: Candi Sewu')
            ->clickLink('Situs adopsi Anda kini Waspada: Candi Sewu')
            ->waitForLocation("/sites/{$site->id}")
            ->assertSee('Waspada'));
    }

    /** TC.Notification.006 (negative) */
    public function test_adopter_is_not_notified_when_the_site_gets_better(): void
    {
        $site = $this->site('Candi Sewu', ['status' => 'threatened', 'threat_score' => 20]);
        SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $this->reporter->id]);
        app(ThreatScoreService::class)->recalculateAll();

        $this->assertSame('safe', $site->fresh()->status);
        $this->browse(fn (Browser $browser) => $browser->loginAs($this->reporter)->visit('/notifikasi')
            ->assertSee('Belum ada notifikasi.'));
    }
}
