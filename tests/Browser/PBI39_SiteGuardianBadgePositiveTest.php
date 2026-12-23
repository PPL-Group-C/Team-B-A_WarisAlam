<?php

namespace Tests\Browser;

use App\Enums\ReportStatus;
use App\Models\SiteBadge;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\AdoptionTestData;
use Tests\DuskTestCase;

/** PBI-39 (Raihan): badge Site Guardian, test case positif. */
class PBI39_SiteGuardianBadgePositiveTest extends DuskTestCase
{
    use AdoptionTestData;

    /** TC.Badge.001: check-in ke-5 (hari berbeda) memberikan badge Site Guardian. */
    public function testBadgeAfterFiveCheckIns(): void
    {
        $site = $this->makeSite('Candi Uji Guardian');
        $citizen = $this->makeCitizen('Rani Penjaga');
        $this->adopt($citizen, $site);
        $this->pastCheckIns($citizen, $site, 4); // 4 hari sebelumnya

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen);

            $this->checkInFromBrowser($browser, $site, 10); // check-in ke-5, hari ini

            $browser->assertSeeIn('[data-testid="badge-awarded"]', "Selamat! Kamu meraih badge Site Guardian untuk {$site->name}.")
                ->assertSeeIn('[data-testid="guardian-progress"]', 'Kamu adalah Site Guardian situs ini')
                ->assertSeeIn('[data-testid="guardian-list"]', 'Rani Penjaga')
                ->assertSeeIn('[data-testid="guardian-list"]', '5 kali check-in')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.Badge.001');
        });

        $badge = SiteBadge::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->sole();
        $this->assertSame(SiteBadge::REASON_CHECKINS, $badge->reason);
    }

    /** TC.Badge.002: laporan terverifikasi ke-3 di situs yang sama memberikan badge. */
    public function testBadgeAfterThreeVerifiedReports(): void
    {
        $site = $this->makeSite('Candi Uji Guardian');
        $citizen = $this->makeCitizen('Bima Pelapor');
        $this->report($citizen, $site, ReportStatus::Verified);
        $this->report($citizen, $site, ReportStatus::Resolved);
        $pending = $this->report($citizen, $site, ReportStatus::Pending);

        $this->assertSame(0, SiteBadge::where('heritage_site_id', $site->id)->count());

        // Moderator menyetujui laporan ketiga; observer memberikan badge.
        $pending->update(['status' => ReportStatus::Verified->value]);

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen)
                ->visit('/sites/'.$site->id)
                ->assertSeeIn('[data-testid="guardian-progress"]', 'Kamu adalah Site Guardian situs ini')
                ->assertSeeIn('[data-testid="guardian-list"]', 'Bima Pelapor')
                ->assertSeeIn('[data-testid="guardian-list"]', '3 laporan terverifikasi')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.Badge.002');
        });

        $badge = SiteBadge::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->sole();
        $this->assertSame(SiteBadge::REASON_REPORTS, $badge->reason);
    }
}
