<?php

namespace Tests\Feature;

use App\Models\DamageReport;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

class ReportVisibilityTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private function report(string $status, array $attributes = []): DamageReport
    {
        return DamageReportFactory::new()->create(['status' => $status, ...$attributes]);
    }

    /** @return list<int> */
    private function feed(): array
    {
        return $this->get('/laporan')->assertOk()->viewData('reports')->pluck('id')->sort()->values()->all();
    }

    public function test_guest_sees_only_accepted_reports(): void
    {
        $accepted = array_map(fn ($s) => $this->report($s)->id, ['verified', 'forwarded', 'in_progress', 'resolved']);
        $hidden = array_map(fn ($s) => $this->report($s)->id, ['draft', 'pending', 'rejected']);

        $this->assertSame($accepted, $this->feed());

        foreach ($accepted as $id) {
            $this->get("/laporan/{$id}")->assertOk();
        }
        foreach ($hidden as $id) {
            $this->get("/laporan/{$id}")->assertNotFound();
            $this->getJson("/laporan/{$id}")->assertNotFound();
        }
    }

    public function test_citizen_can_vote_on_waiting_reports_but_not_on_rejected_ones(): void
    {
        $pending = $this->report('pending');
        $rejected = $this->report('rejected');
        $this->actingAs(User::factory()->create());

        $this->assertSame([$pending->id], $this->feed());
        $this->post("/laporan/{$pending->id}/verifikasi", ['verdict' => 'confirm'])->assertRedirect();
        $this->get("/laporan/{$rejected->id}")->assertNotFound();
        $this->post("/laporan/{$rejected->id}/verifikasi", ['verdict' => 'confirm'])->assertNotFound();

        $this->assertDatabaseCount('report_verifications', 1);
    }

    public function test_owner_and_moderator_can_open_a_rejected_report_without_voting(): void
    {
        $rejected = $this->report('rejected');
        $draft = $this->report('draft');

        $this->actingAs($rejected->user)->get("/laporan/{$rejected->id}")->assertOk()->assertSee('Ditolak');

        $this->actingAs($this->userWithRole('moderator'));
        $this->get("/laporan/{$rejected->id}")->assertOk()->assertDontSee('name="verdict"', false);
        $this->get("/laporan/{$draft->id}")->assertNotFound();
    }

    public function test_accepted_report_is_not_labelled_as_unverified(): void
    {
        $report = $this->report('verified');

        foreach (['/laporan', "/laporan/{$report->id}"] as $page) {
            $this->get($page)->assertSee('Terverifikasi')->assertDontSee('Belum diverifikasi');
        }
    }

    public function test_only_the_right_staff_see_who_sent_an_anonymous_report(): void
    {
        $report = $this->report('forwarded', ['is_anonymous' => true, 'forwarded_province' => 'Bali']);
        $name = $report->user->name;

        foreach ([
            $this->userWithRole('admin'),
            $this->userWithRole('superadmin'),
            $this->userWithRole('instansi', [], ['Bali']),
            $report->user,
        ] as $viewer) {
            $this->assertSame("{$name} (Anonim)", $report->reporterNameFor($viewer));
        }

        foreach ([
            null,
            $this->userWithRole('warga'),
            $this->userWithRole('instansi', [], ['Aceh']),
            $this->userWithRole('instansi', ['is_active' => false], ['Bali']),
            $this->userWithRole('admin', ['is_active' => false]),
        ] as $viewer) {
            $this->assertSame('Pelapor Anonim', $report->reporterNameFor($viewer));
        }

        $report->update(['status' => 'pending']); // not forwarded to the officer yet
        $this->assertSame('Pelapor Anonim', $report->reporterNameFor($this->userWithRole('instansi', [], ['Bali'])));
    }

    public function test_deactivated_account_cannot_report_or_vote(): void
    {
        $report = $this->report('verified');
        $this->actingAs(User::factory()->create(['is_active' => false]));

        $this->get('/laporan/baru')->assertForbidden();
        $this->post('/laporan', ['intent' => 'draft', 'heritage_site_id' => $report->heritage_site_id])->assertForbidden();
        $this->post("/laporan/{$report->id}/verifikasi", ['verdict' => 'confirm'])->assertForbidden();

        $this->assertDatabaseCount('damage_reports', 1);
        $this->assertDatabaseCount('report_verifications', 0);
    }

    public function test_times_are_shown_in_wib(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-22 13:00:00 UTC'));

        $this->assertSame('20:00', $this->report('pending', ['submitted_at' => now()])->fresh()->submitted_at->format('H:i'));
    }
}
