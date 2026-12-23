<?php

namespace Tests\Feature;

use App\Models\HeritageSite;
use App\Models\SitePhoto;
use App\Support\Provinces;
use Database\Seeders\HeritageSiteDataSeeder;
use Database\Seeders\MapDemoSiteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TR-14: 20-30 real sites with history and photos. */
class HeritageSiteDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_sites_get_real_data_once_and_admin_text_is_kept(): void
    {
        $this->seed(MapDemoSiteSeeder::class);
        $edited = HeritageSite::firstWhere('name', 'Raja Ampat');
        $edited->update(['history' => 'Ditulis admin.']);
        $borobudur = HeritageSite::firstWhere('registration_id', 'CB-JTG-MAGELANG-1991-001');
        $borobudur->photos()->create(['path' => 'sites/demo/x/foto-1.svg']);

        $this->seed(HeritageSiteDataSeeder::class);
        $photos = SitePhoto::count();
        $this->seed(HeritageSiteDataSeeder::class);

        $this->assertSame(26, HeritageSite::count());
        $this->assertSame($photos, SitePhoto::count());
        $this->assertSame('Ditulis admin.', $edited->fresh()->history);
        $this->assertNotEmpty($edited->fresh()->facts);
        $this->assertSame(0, $borobudur->photos()->where('path', 'like', 'sites/demo/%')->count());
        $this->assertSame(0, SitePhoto::whereNull('credit')->count());
        // Reports are forwarded by province name, so a typo here would lose them.
        $this->assertEmpty(HeritageSite::pluck('province')->diff(Provinces::options()));

        $new = HeritageSite::firstWhere('name', 'Lawang Sewu');
        $this->get(route('sites.show', $new))->assertOk()->assertSee('Seribu pintu')->assertSee('Wikimedia Commons');
    }
}
