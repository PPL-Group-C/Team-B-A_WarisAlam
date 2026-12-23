<?php

namespace Tests\Browser;

use App\Models\SiteCheckIn;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\AdoptionTestData;
use Tests\DuskTestCase;

/** PBI-38 (Raihan): check-in GPS, test case negatif. */
class PBI38_SiteCheckInNegativeTest extends DuskTestCase
{
    use AdoptionTestData;

    /** TC.CheckIn.003: check-in 3,25 km dari situs (radius 500 m) ditolak. */
    public function testCheckInFarFromSiteIsRejected(): void
    {
        $site = $this->makeSite('Candi Uji Check-in');
        $citizen = $this->makeCitizen();
        $this->adopt($citizen, $site);

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen);

            $this->checkInFromBrowser($browser, $site, 3250);

            $browser->assertPathIs('/sites/'.$site->id)
                ->assertSeeIn('[data-testid="adoption-error"]', 'Check-in gagal: kamu berada 3,3 km dari titik situs. Check-in hanya sah dalam radius 500 m.')
                ->assertSeeIn('[data-testid="my-checkins"]', '0')
                ->assertSeeIn('#adopsi', 'Check-in di Lokasi')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.CheckIn.003');
        });

        $this->assertSame(0, SiteCheckIn::where('heritage_site_id', $site->id)->count());
    }
}
