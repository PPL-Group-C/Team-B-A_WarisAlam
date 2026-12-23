<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PBI13_SiteDetailPageNegativeTest extends DuskTestCase
{
    public function testSiteNotFound(): void
    {
        $missingId = HeritageSite::max('id') + 1; 

        $this->browse(function (Browser $browser) use ($missingId) {
            $browser->visit('/sites/'.$missingId)                          
                ->assertSee('404')
                ->assertSee('Not Found')
                ->assertTitle('Not Found')                                 
                ->assertDontSee('Galeri Foto')                              
                ->screenshot('evidence/TC.Detail.007');
        });
    }
}