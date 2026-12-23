<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PBI14_SiteConditionPositiveTest extends DuskTestCase
{
    public function testSafeStatus(): void
    {
        $site = HeritageSite::where('registration_id', 'CB-JTG-MAGELANG-1991-001')->firstOrFail();

        $this->browse(function (Browser $browser) use ($site) {
            $browser->visit('/sites/'.$site->id)                           
                ->assertSee('Status: Aman')                              
                ->assertSee('Kondisi Situs Saat Ini')                       
                ->assertSee('Belum ada ancaman berarti dari laporan terverifikasi.')
                ->assertSeeIn('[data-testid=threat-score]', '1,4')        
                ->assertAttributeContains('[role=meter] span', 'style', 'left: 7')  
                ->screenshot('evidence/TC.Status.001');
        });
    }
}