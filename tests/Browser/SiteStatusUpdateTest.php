<?php

namespace Tests\Browser;

use App\Enums\ReportStatus;
use App\Models\HeritageSite;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Laravel\Dusk\Browser;
use Tests\Browser\Pages\MapPage;
use Tests\DuskTestCase;

/**
 * PBI-32 (SCRUM-36): after a recalculation the map marker has the colour of the new status.
 *
 * Uses the local database. The recalculation touches every site, so the old
 * scores and statuses are put back after the test.
 */
class SiteStatusUpdateTest extends DuskTestCase
{
    private const SITE = 'Situs Uji Status';

    private const REPORTER = 'status@dusk.warisalam.test';

    /** @var array<int, array<string, mixed>> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanUp();
        $this->before = HeritageSite::query()->toBase()
            ->get(['id', 'status', 'threat_score', 'score_updated_at', 'updated_at'])
            ->map(fn (object $row) => (array) $row)->all();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        foreach ($this->before as $row) {
            HeritageSite::query()->toBase()->where('id', $row['id'])->update($row);
        }

        parent::tearDown();
    }

    public function test_marker_turns_from_green_to_red_after_the_score_rises(): void
    {
        $site = HeritageSiteFactory::new()->create(['name' => self::SITE, 'latitude' => -2.5, 'longitude' => 121.0]);
        $reporter = User::factory()->create(['email' => self::REPORTER]);

        $this->browse(function (Browser $browser) use ($site, $reporter) {
            $this->assertMarker($browser, '#059669', 'Aman');

            DamageReportFactory::new()->count(3)->atSite($site)->status(ReportStatus::Verified)
                ->create(['user_id' => $reporter->id, 'severity' => 5]);
            $this->artisan('sites:recalculate-scores')->assertSuccessful();

            $this->assertMarker($browser, '#dc2626', 'Terancam');
        });
    }

    private function assertMarker(Browser $browser, string $color, string $label): void
    {
        $browser->visit(new MapPage)->waitForMarkers()->zoomToSite(self::SITE);

        $this->assertSame($color, $browser->script(sprintf(
            'return document.querySelector(%s).querySelector(".site-marker__pin").style.getPropertyValue("--pin-color").trim();',
            json_encode(MapPage::markerSelector(self::SITE)),
        ))[0]);

        $browser->click(MapPage::markerSelector(self::SITE))
            ->waitFor('.leaflet-popup .site-popup')
            ->assertSeeIn('.site-popup__status', $label);
    }

    private function cleanUp(): void
    {
        // Deleting the reporter also deletes the reports (cascade), which must go before the site.
        User::where('email', self::REPORTER)->delete();
        HeritageSite::where('name', self::SITE)->delete();
    }
}
