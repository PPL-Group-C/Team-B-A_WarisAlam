<?php

namespace Tests\Browser;

use App\Models\SiteAdoption;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\AdoptionTestData;
use Tests\DuskTestCase;

/** PBI-37 (Raihan): adopsi situs, test case negatif. */
class PBI37_SiteAdoptionNegativeTest extends DuskTestCase
{
    use AdoptionTestData;

    /** TC.Adopt.003: tamu yang belum masuk tidak bisa mengadopsi dan diarahkan ke halaman masuk. */
    public function testGuestCannotAdopt(): void
    {
        $site = $this->makeSite('Candi Uji Adopsi');

        $this->browse(function (Browser $browser) use ($site) {
            $browser->logout()
                ->visit('/sites/'.$site->id)
                ->scrollIntoView('#adopsi')
                ->assertSeeIn('#adopsi', 'Masuk untuk Mengadopsi')
                ->assertDontSeeIn('#adopsi', 'Adopsi Situs Ini')
                ->screenshot('evidence/TC.Adopt.003-card')
                ->clickLink('Masuk untuk Mengadopsi')
                ->waitForLocation('/admin/login')
                ->assertPathIs('/admin/login')
                ->screenshot('evidence/TC.Adopt.003');
        });

        $this->assertSame(0, SiteAdoption::where('heritage_site_id', $site->id)->count());
    }
}
