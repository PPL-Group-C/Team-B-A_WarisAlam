<?php

namespace Tests\Feature\Moderation;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\ReportVerificationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

class ConfirmationReportTest extends TestCase
{
    use RefreshDatabase, CreatesRoleUsers;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = $this->userWithRole('moderator');
    }

    private function report(int $confirms = 0, int $disputes = 0, array $attributes = []): DamageReport
    {
        $report = DamageReportFactory::new()->create($attributes + ['status' => ReportStatus::Pending->value]);
        ReportVerificationFactory::new()->count($confirms)->create(['damage_report_id' => $report->id]);
        ReportVerificationFactory::new()->dispute()->count($disputes)->create(['damage_report_id' => $report->id]);

        return $report;
    }

    /** @return list<int> */
    private function ids(array $query = []): array
    {
        return $this->actingAs($this->moderator)
            ->get(route('moderation.confirmations', $query))
            ->assertOk()
            ->viewData('reports')->pluck('id')->all();
    }

    public function test_only_moderators_can_open_the_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('moderation.confirmations'))
            ->assertForbidden();
    }

    public function test_lists_counts_and_totals(): void
    {
        $this->report(4, 1);
        $this->report(1, 3);
        $this->report();

        $response = $this->actingAs($this->moderator)->get(route('moderation.confirmations'))->assertOk();

        $response->assertSeeInOrder([
            'data-testid="stat-voted">2<',
            'data-testid="stat-confirms">5<',
            'data-testid="stat-disputes">4<',
            'data-testid="stat-disputed">1<',
            'data-testid="row-confirm-count">4<',
            'data-testid="row-dispute-count">1<',
        ], false);
        $this->assertCount(3, $response->viewData('reports'));
    }

    public function test_drafts_are_not_listed_or_counted(): void
    {
        $this->report(2, 0, ['status' => 'draft']);

        $this->assertSame([], $this->ids());
        $this->assertSame(0, $this->actingAs($this->moderator)->get(route('moderation.confirmations'))->viewData('stats')['confirms']);
    }

    public function test_sorting(): void
    {
        $confirmed = $this->report(4, 0);
        $disputed = $this->report(0, 3);
        $busy = $this->report(3, 2);

        $this->assertSame([$confirmed->id, $busy->id, $disputed->id], $this->ids());
        $this->assertSame([$disputed->id, $busy->id, $confirmed->id], $this->ids(['sort' => 'disputes']));
        $this->assertSame($busy->id, $this->ids(['sort' => 'total'])[0]);
    }

    public function test_response_filter(): void
    {
        $confirmed = $this->report(2, 0);
        $disputed = $this->report(1, 2);
        $silent = $this->report();

        $this->assertEqualsCanonicalizing([$confirmed->id, $disputed->id], $this->ids(['response' => 'voted']));
        $this->assertSame([$disputed->id], $this->ids(['response' => 'disputed']));
        $this->assertSame([$silent->id], $this->ids(['response' => 'none']));
    }

    public function test_status_and_code_filters(): void
    {
        $pending = $this->report(1);
        $verified = $this->report(1, 0, ['status' => ReportStatus::Verified->value]);

        $this->assertSame([$verified->id], $this->ids(['status' => 'verified']));
        $this->assertSame([$pending->id], $this->ids(['q' => '#REP-'.$pending->id]));
    }
}
