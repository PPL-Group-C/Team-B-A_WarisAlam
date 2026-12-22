<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Database\Seeders\MapDemoSiteSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI-33: scores and statuses are recalculated every hour. */
class ScoreScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_recalculation_is_due_once_every_hour(): void
    {
        $start = now()->startOfDay();
        $dueMinutes = [];

        for ($minute = 0; $minute < 180; $minute++) {
            $this->travelTo($start->copy()->addMinutes($minute));

            if ($this->scheduledRuns() === 1) {
                $dueMinutes[] = $minute;
            }
        }

        $this->assertSame([0, 60, 120], $dueMinutes);
    }

    public function test_recalculation_is_not_due_between_the_hours(): void
    {
        $start = now()->startOfDay();

        for ($minute = 1; $minute < 60; $minute++) {
            $this->travelTo($start->copy()->addMinutes($minute));

            $this->assertSame(0, $this->scheduledRuns(), "Minute {$minute}");
        }
    }

    public function test_next_run_updates_the_score_after_a_failed_run(): void
    {
        $this->freezeSecond();
        $site = HeritageSiteFactory::new()->create(['threat_score' => 0, 'status' => 'safe']);
        DamageReportFactory::new()->count(3)->atSite($site)->status(ReportStatus::Verified)->create(['severity' => 5]);
        $broken = true;
        HeritageSite::updating(function () use (&$broken) {
            throw_if($broken, new \RuntimeException('boom'));
        });

        try {
            $this->artisan('sites:recalculate-scores')->run();
            $this->fail('The run should have failed.');
        } catch (\RuntimeException) {
            $this->assertSame('safe', $site->refresh()->status);
        }

        $broken = false;
        $this->travel(1)->hours();
        $this->artisan('sites:recalculate-scores')->assertSuccessful();

        $this->assertSame('watch', $site->refresh()->status); // 15 x 0.5^(1 hour / 30 days) = 14.99
        $this->assertEqualsWithDelta(14.99, (float) $site->threat_score, 0.001);
    }

    public function test_demo_sites_get_their_score_from_reports(): void
    {
        $this->freezeSecond();
        $this->seed(MapDemoSiteSeeder::class);
        $reports = DamageReport::count();
        $this->seed(MapDemoSiteSeeder::class);

        $this->assertSame($reports, DamageReport::count(), 'Seeding twice must not add reports.');

        HeritageSite::query()->update(['threat_score' => 0, 'status' => 'safe']);
        $this->artisan('sites:recalculate-scores')->assertSuccessful();

        $expected = array_column(require database_path('data/demo_sites.php'), 'threat_score', 'registration_id');
        foreach (HeritageSite::all() as $site) {
            $this->assertEqualsWithDelta($expected[$site->registration_id], (float) $site->threat_score, 0.01, $site->name);
        }
        $this->assertSame(
            ['safe' => 8, 'threatened' => 4, 'watch' => 6],
            HeritageSite::all()->countBy('status')->sortKeys()->all(),
        );
    }

    private function scheduledRuns(): int
    {
        return $this->app->make(Schedule::class)->dueEvents($this->app)
            ->filter(fn (Event $event) => str_contains($event->command, 'sites:recalculate-scores'))
            ->count();
    }
}
