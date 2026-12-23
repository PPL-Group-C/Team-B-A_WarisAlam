<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\HeritageSite;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** PBI-32 (FR-24): the site status follows its threat score. */
class SiteStatusUpdateTest extends TestCase
{
    use RefreshDatabase;

    private HeritageSite $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->site = HeritageSiteFactory::new()->create();
    }

    /** @return array<string, array{list<int>, string}> */
    public static function severities(): array
    {
        return [
            'score 4' => [[4], 'safe'],
            'score 5' => [[5], 'watch'],
            'score 14' => [[5, 5, 4], 'watch'],
            'score 15' => [[5, 5, 5], 'threatened'],
        ];
    }

    /** @param list<int> $severities */
    #[DataProvider('severities')]
    public function test_status_follows_the_calculated_score(array $severities, string $expected): void
    {
        $this->report(...$severities);

        $this->assertStatusAfterRun($expected);
    }

    public function test_status_drops_again_as_reports_get_older(): void
    {
        $this->report(5, 5, 5);
        $this->assertStatusAfterRun('threatened');

        $this->travel(30)->days();
        $this->assertStatusAfterRun('watch');

        $this->travel(60)->days();
        $this->assertStatusAfterRun('safe');
    }

    public function test_map_data_shows_the_new_status(): void
    {
        $this->report(5, 5, 5);
        $this->assertStatusAfterRun('threatened');

        $this->getJson('/map/sites')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'threatened')
            ->assertJsonPath('data.0.threat_score', 15);
    }

    public function test_reports_that_are_not_accepted_do_not_change_the_status(): void
    {
        foreach ([ReportStatus::Pending, ReportStatus::Rejected] as $status) {
            DamageReportFactory::new()->count(3)->atSite($this->site)->status($status)->create(['severity' => 5]);
        }

        $this->assertStatusAfterRun('safe');
    }

    public function test_map_data_keeps_the_old_status_when_the_run_fails(): void
    {
        $this->report(5, 5, 5);
        $broken = HeritageSiteFactory::new()->create();
        HeritageSite::updating(fn (HeritageSite $site) => $site->is($broken) ? throw new \RuntimeException('boom') : null);

        try {
            $this->artisan('sites:recalculate-scores')->run();
            $this->fail('The run should have failed.');
        } catch (\RuntimeException) {
            $sites = collect($this->getJson('/map/sites')->assertOk()->json('data'));
            $this->assertSame('safe', $sites->firstWhere('id', $this->site->id)['status']);
        }
    }

    private function report(int ...$severities): void
    {
        foreach ($severities as $severity) {
            DamageReportFactory::new()->atSite($this->site)->status(ReportStatus::Verified)->create(['severity' => $severity]);
        }
    }

    private function assertStatusAfterRun(string $expected): void
    {
        $this->artisan('sites:recalculate-scores')->assertSuccessful();

        $this->assertSame($expected, $this->site->refresh()->status);
    }
}
