<?php

namespace Tests\Browser;

use App\Models\SiteAdoption;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\AdoptionTestData;
use Tests\DuskTestCase;

/** PBI-37 (Raihan): adopsi situs, test case positif. */
class PBI37_SiteAdoptionPositiveTest extends DuskTestCase
{
    use AdoptionTestData;

    /** TC.Adopt.001: warga yang sudah masuk mengadopsi situs dari halaman detail situs. */
    public function testCitizenAdoptsSite(): void
    {
        $site = $this->makeSite('Candi Uji Adopsi');
        $citizen = $this->makeCitizen();

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen)
                ->visit('/sites/'.$site->id)
                ->scrollIntoView('#adopsi')
                ->assertSeeIn('#adopsi', 'Adopsi Situs Ini')
                ->click('[data-testid="adopt-button"]')
                ->waitFor('[data-testid="adoption-status"]')
                ->assertSeeIn('[data-testid="adoption-status"]', "Kamu sekarang mengadopsi {$site->name}.")
                ->assertSeeIn('#adopsi', 'Kamu mengadopsi situs ini')
                ->assertSeeIn('#adopsi', 'Check-in di Lokasi')
                ->assertSeeIn('#adopsi', 'Berhenti Adopsi')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.Adopt.001');
        });

        $this->assertTrue(SiteAdoption::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->exists());
    }

    /** TC.Adopt.002: berhenti adopsi, riwayat check-in dan badge tetap tersimpan. */
    public function testCitizenStopsAdoptionAndKeepsHistory(): void
    {
        $site = $this->makeSite('Candi Uji Adopsi');
        $citizen = $this->makeCitizen();
        $this->adopt($citizen, $site);
        $this->pastCheckIns($citizen, $site, 1);
        SiteBadge::create([
            'heritage_site_id' => $site->id,
            'user_id' => $citizen->id,
            'type' => SiteBadge::GUARDIAN,
            'reason' => SiteBadge::REASON_CHECKINS,
            'awarded_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($site, $citizen) {
            $browser->loginAs($citizen)
                ->visit('/sites/'.$site->id)
                ->scrollIntoView('#adopsi')
                ->assertSeeIn('#adopsi', 'Berhenti Adopsi')
                ->script('window.confirm = () => true;'); // setujui dialog konfirmasi

            $browser->click('[data-testid="unadopt-button"]')
                ->waitFor('[data-testid="adoption-status"]')
                ->assertSeeIn('[data-testid="adoption-status"]', "Kamu berhenti mengadopsi {$site->name}. Riwayat check-in dan badge-mu tetap tersimpan.")
                ->assertSeeIn('#adopsi', 'Adopsi Situs Ini')
                ->scrollIntoView('#adopsi')
                ->screenshot('evidence/TC.Adopt.002');
        });

        $this->assertFalse(SiteAdoption::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->exists());
        $this->assertSame(1, SiteCheckIn::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->count());
        $this->assertSame(1, SiteBadge::where('heritage_site_id', $site->id)->where('user_id', $citizen->id)->count());
    }
}
