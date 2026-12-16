<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PBI14_SiteConditionNegativeTest extends DuskTestCase
{
    public function testScoreAboveMaximum(): void
    {
        $site = HeritageSite::where('registration_id', 'DEMO-ACH-LEUSER')->firstOrFail();

        $this->browse(function (Browser $browser) use ($site) {
            $browser->visit('/sites/'.$site->id)                           
                ->assertSee('Status: Terancam')
                ->assertSee('Ancaman tinggi; situs perlu penanganan prioritas.')
                ->assertSeeIn('[data-testid=threat-score]', '21,4')        
                ->assertAttributeContains('[role=meter] span', 'style', 'left: 100%') 
                ->screenshot('evidence/TC.Status.007');
        });
    }
}