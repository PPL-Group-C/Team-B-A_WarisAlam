<?php

namespace Tests\Browser;

use App\Models\SiteBadge;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\AdoptionTestData;
use Tests\DuskTestCase;

/** PBI-39 (Raihan): badge Site Guardian, test case negatif. */
class PBI39_SiteGuardianBadgeNegativeTest extends DuskTestCase
{
    use AdoptionTestData;

    /** TC.Badge.003: baru 4 check-in, badge belum diberikan dan progres 4/5 terlihat. */
    public function testFourCheckInsAreNotEnough(): void
    {
        $site = $this->makeSite('Candi Uji Guardian');
        $citizen = $this->makeCitizen();
        $this->adopt($citizen, $site);
        $this->pastCheckIns($citizen, $site, 3); // 3 hari sebelumnya

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen);

            $this->checkInFromBrowser($browser, $site, 10); // check-in ke-4, hari ini

            $browser->assertSeeIn('[data-testid="adoption-status"]', 'Check-in berhasil!')
                ->assertMissing('[data-testid="badge-awarded"]')
                ->assertSeeIn('[data-testid="guardian-progress"]', 'Menuju badge Site Guardian')
                ->assertSeeIn('[data-testid="guardian-progress"]', '4/5')
                ->assertSeeIn('[data-testid="guardian-list"]', 'Belum ada Site Guardian di situs ini.')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.Badge.003');
        });

        $this->assertSame(0, SiteBadge::where('heritage_site_id', $site->id)->count());
    }
}
