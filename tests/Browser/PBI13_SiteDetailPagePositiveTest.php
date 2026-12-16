<?php

namespace Tests\Browser;

use App\Models\HeritageSite;
use Laravel\Dusk\Browser;
use Tests\Browser\Pages\MapPage;
use Tests\DuskTestCase;

class PBI13_SiteDetailPagePositiveTest extends DuskTestCase
{
    public function testDetailFromMap(): void
    {
        $site = HeritageSite::where('registration_id', 'CB-JTG-MAGELANG-1991-001')->firstOrFail();

        $this->browse(function (Browser $browser) use ($site) {
            $browser->visit(new MapPage)                                    
                ->waitForMarkers()                                         
                ->type('#filter-search', 'Borobudur')                       
                ->waitForTextIn('#filter-count', 'Menampilkan 1 dari', 10) 
                ->waitUntil('!document.querySelector(".leaflet-zoom-anim, .leaflet-cluster-anim")', 10)
                ->pause(500)                                                
                ->zoomToSite($site->name)                                  
                ->click(MapPage::markerSelector($site->name))              
                ->waitFor('.leaflet-popup .site-popup', 10)               
                ->assertSeeIn('.site-popup', $site->name)
                ->assertSeeIn('.site-popup', 'Lihat Detail Situs')
                ->clickLink('Lihat Detail Situs')                           
                ->waitForLocation('/sites/'.$site->id)
                ->assertPathIs('/sites/'.$site->id)
                ->assertSee('Candi Borobudur (Magelang)')
                ->screenshot('evidence/TC.Detail.001');
        });
    }
}