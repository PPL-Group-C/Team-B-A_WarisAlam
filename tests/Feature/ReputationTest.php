<?php

namespace Tests\Feature;

use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\ReputationEvent;
use App\Models\User;
use App\Support\Reputation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReputationTest extends TestCase
{
    use RefreshDatabase;

    private function report(User $owner, array $attributes = []): DamageReport
    {
        $site = HeritageSite::firstOrCreate(
            ['registration_id' => 'CB-TEST-REP'],
            ['name' => 'Candi Uji', 'latitude' => -7.75, 'longitude' => 110.49],
        );

        return DamageReport::create(array_merge([
            'user_id' => $owner->id,
            'heritage_site_id' => $site->id,
            'status' => 'pending',
            'category' => 'vandalism',
            'severity' => 3,
            'description' => 'Coretan spidol pada relief.',
            'submitted_at' => now(),
        ], $attributes));
    }

    private function points(User $user): int
    {
        return (int) $user->fresh()->reputation_points;
    }

    // ---- moderation outcomes ------------------------------------------------------------

    public function test_an_approved_report_earns_points(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        $report->update(['status' => 'verified']);

        $this->assertSame(10, $this->points($owner));
        $this->assertDatabaseHas('reputation_events', ['damage_report_id' => $report->id, 'outcome' => 'approved', 'points' => 10]);
    }

    public function test_a_rejected_report_loses_points(): void
    {
        $owner = User::factory()->create();

        $this->report($owner)->update(['status' => 'rejected']);

        $this->assertSame(-10, $this->points($owner));
    }

    public function test_a_duplicate_report_costs_two_points(): void
    {
        $owner = User::factory()->create();

        $this->report($owner)->update(['rejected_as_duplicate' => true]);

        $this->assertSame(-2, $this->points($owner));
    }

    public function test_pending_and_draft_reports_earn_nothing(): void
    {
        $owner = User::factory()->create();

        $this->report($owner);
        $this->report($owner, ['status' => 'draft', 'submitted_at' => null]);

        $this->assertSame(0, $this->points($owner));
        $this->assertDatabaseCount('reputation_events', 0);
    }

    public function test_a_changed_decision_replaces_the_old_points(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        $report->update(['status' => 'verified']);
        $report->update(['status' => 'rejected']);

        $this->assertSame(-10, $this->points($owner));          // not 0, and not +10 - 10 stacked twice
        $this->assertDatabaseCount('reputation_events', 1);
    }

    public function test_reverting_to_pending_removes_the_points(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        $report->update(['status' => 'verified']);
        $report->update(['status' => 'pending']);

        $this->assertSame(0, $this->points($owner));
        $this->assertDatabaseCount('reputation_events', 0);
    }

    public function test_saving_without_a_decision_change_does_not_double_count(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        $report->update(['status' => 'verified']);
        $report->update(['description' => 'Deskripsi diperbarui oleh pelapor.']);

        $this->assertSame(10, $this->points($owner));
    }

    public function test_points_stay_when_an_approved_report_moves_through_the_flow(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        foreach (['verified', 'forwarded', 'in_progress', 'resolved'] as $status) {
            $report->update(['status' => $status]);

            $this->assertSame(10, $this->points($owner), "points lost at status {$status}");
        }

        $this->assertDatabaseCount('reputation_events', 1);
    }

    // ---- community outcomes -------------------------------------------------------------

    public function test_enough_confirmations_earn_community_points(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        User::factory()->count(DamageReport::CONFIRMS_TO_VERIFY)->create()->each(
            fn (User $u) => $this->actingAs($u)->post(route('reports.verify', $report), ['verdict' => 'confirm'])
        );

        $this->assertSame(5, $this->points($owner));
    }

    public function test_enough_disputes_cost_community_points(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        User::factory()->count(DamageReport::DISPUTES_TO_FLAG)->create()->each(
            fn (User $u) => $this->actingAs($u)->post(route('reports.verify', $report), [
                'verdict' => 'dispute', 'comment' => 'Kondisi di lapangan tidak seperti pada foto.',
            ])
        );

        $this->assertSame(-5, $this->points($owner));
    }

    public function test_withdrawing_a_vote_can_take_the_community_points_back(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);
        $voters = User::factory()->count(DamageReport::CONFIRMS_TO_VERIFY)->create();

        foreach ($voters as $voter) {
            $this->actingAs($voter)->post(route('reports.verify', $report), ['verdict' => 'confirm']);
        }
        $this->assertSame(5, $this->points($owner));

        $this->actingAs($voters->first())->delete(route('reports.unverify', $report));

        $this->assertSame(0, $this->points($owner));
    }

    public function test_moderation_and_community_points_add_up(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        $report->update(['status' => 'verified']);
        User::factory()->count(DamageReport::CONFIRMS_TO_VERIFY)->create()->each(
            fn (User $u) => $this->actingAs($u)->post(route('reports.verify', $report), ['verdict' => 'confirm'])
        );

        $this->assertSame(15, $this->points($owner));
    }

    public function test_points_belong_only_to_the_report_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->report($owner)->update(['status' => 'verified']);

        $this->assertSame(0, $this->points($other));
    }

    // ---- tiers --------------------------------------------------------------------------

    public function test_tier_boundaries(): void
    {
        $this->assertSame('Relawan Baru', Reputation::tier(0));
        $this->assertSame('Relawan Baru', Reputation::tier(99));
        $this->assertSame('Relawan Pratama', Reputation::tier(100));
        $this->assertSame('Relawan Pratama', Reputation::tier(480));
        $this->assertSame('Relawan Madya', Reputation::tier(500));
        $this->assertSame('Relawan Utama', Reputation::tier(1000));
    }

    public function test_the_visible_score_never_goes_below_zero(): void
    {
        $this->assertSame(0, Reputation::score(-25));
        $this->assertSame('Relawan Baru', Reputation::tier(-25));
    }

    // ---- points page --------------------------------------------------------------------

    public function test_the_points_page_shows_only_my_history(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->report($me)->update(['status' => 'verified']);
        $othersReport = $this->report($other);
        $othersReport->update(['status' => 'rejected']);

        // The points total is written with a query, so reload the user the way a real request would.
        $this->actingAs($me->fresh())->get(route('reputation.index'))
            ->assertOk()
            ->assertSee('10 Poin')
            ->assertSee('Laporan disetujui moderator')
            // Not the rule text: "Laporan ditolak moderator" is always listed in the
            // "Cara Poin Dihitung" box. Check the other user's history row instead.
            ->assertDontSee('Laporan #'.$othersReport->id.' ');
    }

    public function test_the_ledger_has_one_row_per_report_and_source(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);

        $report->update(['status' => 'verified']);
        $report->update(['status' => 'rejected']);

        $this->assertSame(1, ReputationEvent::where('damage_report_id', $report->id)->where('source', 'moderation')->count());
    }
}
