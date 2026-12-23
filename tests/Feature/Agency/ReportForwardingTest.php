<?php

namespace Tests\Feature\Agency;

use App\Enums\ForwardingOutcome;
use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\User;
use App\Services\ReportForwardingService;
use App\Services\ReportStatusService;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/**
 * PBI-25: laporan yang disetujui moderator diteruskan otomatis ke instansi
 * yang ditugaskan untuk provinsi situs laporan.
 */
class ReportForwardingTest extends TestCase
{
    use CreatesRoleUsers, RefreshDatabase;

    private User $moderator;

    private HeritageSite $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = $this->userWithRole('moderator');
        $this->site = HeritageSiteFactory::new()->create(['name' => 'Candi Borobudur', 'province' => 'Jawa Tengah']);
    }

    private function pending(?HeritageSite $site = null): DamageReport
    {
        return DamageReportFactory::new()->atSite($site ?? $this->site)->create(['severity' => 3]);
    }

    private function approve(DamageReport $report)
    {
        return $this->actingAs($this->moderator)->post(route('moderation.approve', $report));
    }

    // ---- Penerusan otomatis saat disetujui --------------------------------

    public function test_approved_report_is_forwarded_to_agency_of_site_province(): void
    {
        $this->userWithRole('instansi', ['name' => 'BPK Wilayah X'], ['Jawa Tengah']);
        $report = $this->pending();

        $this->approve($report)->assertSessionHas('success', fn ($msg) => str_contains($msg, 'diteruskan ke instansi Provinsi Jawa Tengah'));

        $report->refresh();
        $this->assertSame(ReportStatus::Forwarded->value, $report->status);
        $this->assertSame('Jawa Tengah', $report->forwarded_province);
        $this->assertNotNull($report->forwarded_at);
        $this->assertSame($this->moderator->id, $report->moderated_by, 'Moderator penyetuju tidak tertimpa.');

        $history = $report->statusHistories()->reorder('id')->get();
        $this->assertSame(
            [[ReportStatus::Pending, ReportStatus::Verified], [ReportStatus::Verified, ReportStatus::Forwarded]],
            $history->map(fn ($h) => [$h->from_status, $h->to_status])->all(),
        );
        $this->assertNull($history->last()->changed_by, 'Penerusan dicatat sebagai tindakan sistem.');
        $this->assertSame('Diteruskan ke instansi Provinsi Jawa Tengah (1 petugas).', $history->last()->note);
    }

    public function test_report_stays_verified_when_province_has_no_agency(): void
    {
        $this->userWithRole('instansi', [], ['DI Yogyakarta']); // provinsi lain
        $report = $this->pending();

        $this->approve($report)->assertSessionHas('success', fn ($msg) => str_contains($msg, 'belum ada petugas instansi aktif untuk Provinsi Jawa Tengah'));

        $report->refresh();
        $this->assertSame(ReportStatus::Verified->value, $report->status);
        $this->assertNull($report->forwarded_province);
        $this->assertSame(1, $report->statusHistories()->count());
    }

    public function test_only_active_users_with_agency_role_count_as_agency(): void
    {
        $this->userWithRole('instansi', ['is_active' => false], ['Jawa Tengah']);
        $this->userWithRole('moderator', [], ['Jawa Tengah']);
        $report = $this->pending();

        $this->approve($report);

        $this->assertSame(ReportStatus::Verified->value, $report->fresh()->status);
    }

    public function test_site_without_province_is_not_forwarded(): void
    {
        $this->userWithRole('instansi', [], ['Jawa Tengah']);
        $report = $this->pending(HeritageSiteFactory::new()->create(['province' => null]));

        $this->approve($report)->assertSessionHas('success', fn ($msg) => str_contains($msg, 'provinsi situs belum diisi'));

        $this->assertSame(ReportStatus::Verified->value, $report->fresh()->status);
    }

    public function test_province_match_ignores_case_and_spaces(): void
    {
        $this->userWithRole('instansi', [], ['jawa tengah ']);
        $report = $this->pending(HeritageSiteFactory::new()->create(['province' => ' Jawa Tengah']));

        $this->approve($report);

        $report->refresh();
        $this->assertSame(ReportStatus::Forwarded->value, $report->status);
        $this->assertSame('Jawa Tengah', $report->forwarded_province);
    }

    public function test_rejected_report_is_never_forwarded(): void
    {
        $this->userWithRole('instansi', [], ['Jawa Tengah']);
        $report = $this->pending();

        $this->actingAs($this->moderator)->post(route('moderation.reject', $report), [
            'rejection_reason' => 'Foto tidak menunjukkan kerusakan apa pun.',
        ]);

        $report->refresh();
        $this->assertSame(ReportStatus::Rejected->value, $report->status);
        $this->assertNull($report->forwarded_province);
    }

    public function test_forwarding_dispatches_status_event_for_other_features(): void
    {
        $report = $this->pending();
        app(ReportStatusService::class)->transition($report, ReportStatus::Verified, $this->moderator); // belum ada instansi
        $this->userWithRole('instansi', [], ['Jawa Tengah']);

        Event::fake([ReportStatusChanged::class]);
        $outcome = app(ReportForwardingService::class)->forward($report->fresh());

        $this->assertSame(ForwardingOutcome::Forwarded, $outcome);
        Event::assertDispatched(ReportStatusChanged::class, fn ($e) => $e->to === ReportStatus::Forwarded && $e->actor === null);
    }

    public function test_service_refuses_reports_that_are_not_verified(): void
    {
        $this->userWithRole('instansi', [], ['Jawa Tengah']);

        foreach ([ReportStatus::Pending, ReportStatus::Rejected, ReportStatus::Forwarded] as $status) {
            $report = DamageReportFactory::new()->atSite($this->site)->status($status)->create();

            $this->assertSame(ForwardingOutcome::NotVerified, app(ReportForwardingService::class)->forward($report));
            $this->assertSame($status->value, $report->fresh()->status);
        }
    }

    // ---- Penerusan ulang ---------------------------------------------------

    public function test_moderator_can_forward_again_after_agency_is_assigned(): void
    {
        $report = $this->pending();
        $this->approve($report);
        $this->actingAs($this->moderator)->get('/moderasi?status=verified&report='.$report->id)
            ->assertSee('Belum Diteruskan ke Instansi')
            ->assertSee('belum ada petugas instansi aktif untuk Provinsi Jawa Tengah');

        $this->post(route('moderation.forward', $report))
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'belum diteruskan'));

        $this->userWithRole('instansi', [], ['Jawa Tengah']);
        $this->post(route('moderation.forward', $report))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'telah diteruskan ke instansi Provinsi Jawa Tengah'));

        $report->refresh();
        $this->assertSame(ReportStatus::Forwarded->value, $report->status);
        $this->assertSame($this->moderator->id, $report->statusHistories()->reorder('id')->get()->last()->changed_by);

        $this->get('/moderasi?status=forwarded&report='.$report->id)
            ->assertSee('Diteruskan ke Instansi')
            ->assertSee('Instansi Provinsi')
            ->assertDontSee('data-action="forward"', false);
    }

    public function test_agency_officer_cannot_trigger_forwarding(): void
    {
        $report = DamageReportFactory::new()->atSite($this->site)->status(ReportStatus::Verified)->create();

        $this->actingAs($this->userWithRole('instansi', [], ['Jawa Tengah']))
            ->post(route('moderation.forward', $report))
            ->assertForbidden();
    }

    public function test_command_forwards_pending_reports_after_agency_is_assigned(): void
    {
        $waiting = $this->pending();
        $this->approve($waiting);
        $otherProvince = $this->pending(HeritageSiteFactory::new()->create(['province' => 'Bali']));
        $this->approve($otherProvince);
        $this->assertSame(ReportStatus::Verified->value, $waiting->fresh()->status);

        // Admin kemudian menugaskan petugas untuk Jawa Tengah.
        $this->userWithRole('instansi', [], ['Jawa Tengah']);

        $this->artisan('reports:forward-verified')
            ->expectsOutput('Diteruskan: 1 laporan.')
            ->expectsOutput('Belum ada instansi: 1 laporan.')
            ->assertSuccessful();

        $this->assertSame(ReportStatus::Forwarded->value, $waiting->fresh()->status);
        $this->assertSame(ReportStatus::Verified->value, $otherProvince->fresh()->status);
    }
}
