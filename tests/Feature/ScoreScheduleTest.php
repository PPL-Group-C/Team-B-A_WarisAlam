<?php

namespace Tests\Feature;

use App\Models\DamageReport;
use App\Models\HeritageSite;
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
