<?php

namespace Tests\Browser;

use App\Models\SiteCheckIn;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\AdoptionTestData;
use Tests\DuskTestCase;

/** PBI-38 (Raihan): check-in GPS, test case positif. */
class PBI38_SiteCheckInPositiveTest extends DuskTestCase
{
    use AdoptionTestData;

    /** TC.CheckIn.001: check-in 120 m dari titik situs (radius 500 m) tercatat. */
    public function testCheckInInsideRadius(): void
    {
        $site = $this->makeSite('Candi Uji Check-in');
        $citizen = $this->makeCitizen();
        $this->adopt($citizen, $site);

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen);

            $this->checkInFromBrowser($browser, $site, 120);

            $browser->assertSeeIn('[data-testid="adoption-status"]', 'Check-in berhasil! Kamu berada 120 m dari titik situs.')
                ->assertSeeIn('[data-testid="my-checkins"]', '1')
                ->assertSeeIn('#adopsi', 'Sudah Check-in Hari Ini')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.CheckIn.001');
        });

        $checkIn = SiteCheckIn::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->sole();
        $this->assertSame(120, $checkIn->distance_m);
        $this->assertSame(8, $checkIn->accuracy_m);
    }

    /** TC.CheckIn.002: situs dengan radius sendiri (5 km) menerima check-in dari 3,25 km. */
    public function testSiteWithOwnRadius(): void
    {
        $park = $this->makeSite('Taman Nasional Uji', ['checkin_radius_m' => 5000]);
        $citizen = $this->makeCitizen();
        $this->adopt($citizen, $park);

        $this->browse(function (Browser $browser) use ($park, $citizen) {
            $browser->loginAs($citizen)
                ->visit('/sites/'.$park->id)
                ->assertSeeIn('[data-testid="checkin-radius"]', '5,0 km');

            $this->checkInFromBrowser($browser, $park, 3250);

            $browser->assertSeeIn('[data-testid="adoption-status"]', 'Check-in berhasil! Kamu berada 3,3 km dari titik situs.')
                ->assertMissing('[data-testid="adoption-error"]')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.CheckIn.002');
        });

        $this->assertSame(1, SiteCheckIn::where('heritage_site_id', $park->id)->count());
    }
}
