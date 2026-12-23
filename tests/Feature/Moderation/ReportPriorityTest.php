<?php

namespace Tests\Feature\Moderation;

use App\Models\DamageReport;
use App\Models\User;
use App\Support\ReportPriority;
use Database\Factories\DamageReportFactory;
use Database\Factories\ReportVerificationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/**
 * Revisi Sprint 1: antrean diurutkan otomatis dari laporan paling mendesak.
 * Skor = tingkat kerusakan × 2 + konfirmasi (maks. 3) − bantahan (maks. 3) + lama menunggu.
 */
class ReportPriorityTest extends TestCase
{
    use RefreshDatabase, CreatesRoleUsers;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = $this->userWithRole('moderator');
    }

    private function pending(int $severity, int $minutesAgo): DamageReport
    {
        return DamageReportFactory::new()
            ->state(['severity' => $severity])
            ->submittedAt(now()->subMinutes($minutesAgo))
            ->create();
    }

    private function vote(DamageReport $report, int $confirms, int $disputes = 0): void
    {
        ReportVerificationFactory::new()->count($confirms)->create(['damage_report_id' => $report->id]);
        ReportVerificationFactory::new()->dispute()->count($disputes)->create(['damage_report_id' => $report->id]);
    }

    private function queue(string $query = ''): array
    {
        return $this->actingAs($this->moderator)->get('/moderasi'.$query)
            ->assertOk()
            ->viewData('queue')->pluck('priority_score', 'id')->map(fn ($s) => (int) $s)->all();
    }

    public function test_default_sort_is_priority(): void
    {
        $minor = $this->pending(1, 30);              // 2
        $oldMinor = $this->pending(2, 60 * 50);      // 4 + 2 (menunggu ≥ 48 jam) = 6
        $critical = $this->pending(5, 10);           // 10
        $confirmed = $this->pending(3, 20);          // 6 + 2 = 8
        $disputed = $this->pending(4, 15);           // 8 − 3 = 5
        $this->vote($confirmed, 2);
        $this->vote($disputed, 0, 3);

        $response = $this->actingAs($this->moderator)->get('/moderasi')->assertOk();

        $this->assertSame('priority', $response->viewData('filters')['sort']);
        $this->assertSame(
            [$critical->id => 10, $confirmed->id => 8, $oldMinor->id => 6, $disputed->id => 5, $minor->id => 2],
            $this->queue(),
        );
        $this->assertSame($critical->id, $response->viewData('selected')->id, 'Laporan paling mendesak terpilih otomatis.');
    }

    public function test_waiting_time_adds_points_at_24_and_48_hours(): void
    {
        $fresh = $this->pending(3, 60 * 24 - 1);   // belum 24 jam
        $day = $this->pending(3, 60 * 24 + 1);     // lewat 24 jam
        $twoDays = $this->pending(3, 60 * 48 + 1); // lewat 48 jam

        $scores = $this->queue();

        $this->assertSame(6, $scores[$fresh->id]);
        $this->assertSame(7, $scores[$day->id]);
        $this->assertSame(8, $scores[$twoDays->id]);
    }

    public function test_votes_are_capped_so_severity_stays_dominant(): void
    {
        $popularMinor = $this->pending(1, 30);
        $this->vote($popularMinor, 10);              // 2 + 3 (maks.) = 5, bukan 12
        $heavilyDisputed = $this->pending(5, 30);
        $this->vote($heavilyDisputed, 0, 10);        // 10 − 3 (maks.) = 7
        $severe = $this->pending(4, 30);             // 8

        $this->assertSame(
            [$severe->id => 8, $heavilyDisputed->id => 7, $popularMinor->id => 5],
            $this->queue(),
        );
    }

    public function test_equal_scores_keep_the_older_report_first(): void
    {
        $newer = $this->pending(4, 30);
        $older = $this->pending(4, 120);

        $this->assertSame([$older->id, $newer->id], array_keys($this->queue()));
    }

    public function test_other_sorts_still_work(): void
    {
        $old = $this->pending(1, 60 * 3);
        $new = $this->pending(5, 10);

        $this->assertSame([$new->id, $old->id], array_keys($this->queue()));
        $this->assertSame([$old->id, $new->id], array_keys($this->queue('?sort=oldest')));
        $this->assertSame([$new->id, $old->id], array_keys($this->queue('?sort=severity')));
    }

    public function test_level_thresholds(): void
    {
        $this->assertSame(ReportPriority::HIGH, ReportPriority::level(10));
        $this->assertSame(ReportPriority::HIGH, ReportPriority::level(8));
        $this->assertSame(ReportPriority::MEDIUM, ReportPriority::level(7));
        $this->assertSame(ReportPriority::MEDIUM, ReportPriority::level(5));
        $this->assertSame(ReportPriority::LOW, ReportPriority::level(4));
        $this->assertSame(ReportPriority::LOW, ReportPriority::level(null));
    }

    public function test_priority_badge_is_shown_on_pending_cards(): void
    {
        $critical = $this->pending(5, 10);
        $minor = $this->pending(1, 10);

        $this->actingAs($this->moderator)->get('/moderasi')
            ->assertOk()
            ->assertSee('Urutan: Prioritas tertinggi (otomatis)')
            ->assertSee('data-priority="high"', false)
            ->assertSee('data-priority="low"', false)
            ->assertSeeInOrder(['data-report-card="'.$critical->id.'"', 'Prioritas Tinggi', 'data-report-card="'.$minor->id.'"', 'Prioritas Rendah'], false);
    }
}
