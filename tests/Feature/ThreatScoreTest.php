<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** PBI-31 (FR-23): score = Σ (severity × verification weight × 0.5^(age in days / 30)). */
class ThreatScoreTest extends TestCase
{
    use RefreshDatabase;

    private HeritageSite $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->site = HeritageSiteFactory::new()->create();
    }

    public function test_new_report_counts_its_full_severity(): void
    {
        $this->report(severity: 4);

        $this->assertScore(4.0);
    }

    public function test_score_halves_every_30_days(): void
    {
        $this->report(severity: 4, daysAgo: 30);
        $this->assertScore(2.0);

        $this->travel(30)->days();
        $this->assertScore(1.0);
    }

    public function test_reports_of_a_site_are_added_up(): void
    {
        $this->report(severity: 5);
        $this->report(severity: 4, daysAgo: 30);
        $this->report(severity: 4, daysAgo: 60);

        $this->assertScore(8.0);
    }

    /** @return array<string, array{int, int, float}> */
    public static function votes(): array
    {
        return [
            'confirmed by citizens' => [3, 0, 6.0],
            'too few confirmations' => [2, 0, 4.0],
            'disputed by citizens' => [0, 2, 2.0],
        ];
    }

    #[DataProvider('votes')]
    public function test_citizen_votes_change_the_weight(int $confirms, int $disputes, float $expected): void
    {
        $report = $this->report(severity: 4);

        foreach ([...array_fill(0, $confirms, 'confirm'), ...array_fill(0, $disputes, 'dispute')] as $verdict) {
            $report->verifications()->create(['user_id' => User::factory()->create()->id, 'verdict' => $verdict]);
        }

        $this->assertScore($expected);
    }

    public function test_pending_rejected_and_duplicate_reports_are_ignored(): void
    {
        $parent = $this->report(severity: 3);
        $this->report(severity: 5, attributes: ['status' => ReportStatus::Pending->value]);
        $this->report(severity: 5, attributes: ['status' => ReportStatus::Rejected->value]);
        $this->report(severity: 5, attributes: ['duplicate_of_id' => $parent->id]);

        $this->assertScore(3.0);
    }

    public function test_a_resolved_report_no_longer_counts_and_the_site_becomes_safe_again(): void
    {
        $this->report(severity: 5, attributes: ['status' => ReportStatus::Forwarded->value]);
        $this->report(severity: 5, attributes: ['status' => ReportStatus::InProgress->value]);
        $this->report(severity: 5);
        $this->assertScore(15.0);
        $this->assertSame('threatened', $this->site->status);

        DamageReport::query()->update(['status' => ReportStatus::Resolved->value]);

        $this->assertScore(0.0);
        $this->assertSame('safe', $this->site->status);
    }

    public function test_reports_of_other_sites_are_not_counted_and_old_score_is_cleared(): void
    {
        $this->site->update(['threat_score' => 18.3]);
        DamageReportFactory::new()->status(ReportStatus::Verified)->create();

        $this->assertScore(0.0);
        $this->assertNotNull($this->site->score_updated_at);
    }

    public function test_failed_run_keeps_the_previous_scores_and_statuses(): void
    {
        $this->site->update(['threat_score' => 7.5, 'status' => 'watch']);
        $broken = HeritageSiteFactory::new()->create();
        HeritageSite::updating(fn (HeritageSite $site) => $site->is($broken) ? throw new \RuntimeException('boom') : null);

        try {
            $this->artisan('sites:recalculate-scores')->run();
            $this->fail('The run should have failed.');
        } catch (\RuntimeException) {
            $this->assertEquals(7.5, $this->site->refresh()->threat_score);
            $this->assertSame('watch', $this->site->status);
        }
    }

    private function report(int $severity, int $daysAgo = 0, array $attributes = []): DamageReport
    {
        return DamageReportFactory::new()
            ->atSite($this->site)
            ->status(ReportStatus::Verified)
            ->submittedAt(now()->subDays($daysAgo))
            ->create(['severity' => $severity, ...$attributes]);
    }

    private function assertScore(float $expected): void
    {
        $this->artisan('sites:recalculate-scores')->assertSuccessful();

        $this->assertEqualsWithDelta($expected, (float) $this->site->refresh()->threat_score, 0.001);
    }
}
