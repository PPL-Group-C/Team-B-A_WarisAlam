<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PBI15_SiteCaseHistoryNegativeTest extends DuskTestCase
{
    public function testEmptyHistory(): void
    {
        $site = HeritageSite::where('registration_id', 'CB-JMB-MUAROJAMBI-2013-001')->firstOrFail();

        $this->browse(function (Browser $browser) use ($site) {
            $browser->visit('/sites/'.$site->id)                           
                ->assertSeeIn('#riwayat-laporan', '0 laporan')             
                ->assertSeeIn('#riwayat-laporan', 'Belum ada laporan kerusakan terverifikasi.')
                ->assertDontSeeIn('#riwayat-laporan', '#REP-0003')          
                ->assertDontSeeIn('#riwayat-laporan', '#REP-0011')         
                ->scrollIntoView('#riwayat-laporan')
                ->screenshot('evidence/TC.History.005');
        });
    }
}
