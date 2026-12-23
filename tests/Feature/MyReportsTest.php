<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\User;
use App\Services\ReportStatusService;
use Database\Factories\DamageReportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

class MyReportsTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private function report(User $owner, array $attributes = []): DamageReport
    {
        return DamageReportFactory::new()->create(['user_id' => $owner->id, ...$attributes]);
    }

    public function test_list_has_every_own_report_and_nobody_elses(): void
    {
        $me = User::factory()->create();
        $mine = array_map(fn ($s) => $this->report($me, ['status' => $s])->id, ['pending', 'rejected', 'resolved']);
        // A draft only needs a site.
        $mine[] = $this->report($me, ['status' => 'draft', 'category' => null, 'severity' => null, 'submitted_at' => null])->id;
        $this->report(User::factory()->create(), ['status' => 'verified']);

        $page = $this->actingAs($me)->get('/laporan/saya')->assertOk()->assertSee('Draf')->assertSee('Belum dikirim');

        $this->assertSame(array_reverse($mine), $page->viewData('reports')->pluck('id')->all());
        foreach ($mine as $id) {
            $this->get("/laporan/{$id}")->assertOk()->assertSee('Perkembangan Laporan');
        }
    }

    public function test_guest_and_deactivated_account_cannot_open_the_list(): void
    {
        $this->get('/laporan/saya')->assertRedirect(route('filament.admin.auth.login'));
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/laporan/saya')->assertForbidden();
    }

    public function test_owner_follows_the_stages_in_order_without_the_note_for_the_agency(): void
    {
        $me = User::factory()->create();
        $report = $this->report($me);
        $statuses = app(ReportStatusService::class);

        $this->actingAs($me)->get("/laporan/{$report->id}")->assertSee('Menunggu diperiksa moderator.');

        // Without an officer the listener does not forward the report, so each step is made here.
        $statuses->transition($report, ReportStatus::Verified, note: 'Catatan rahasia untuk instansi');
        $statuses->transition($report, ReportStatus::Forwarded);
        $statuses->transition($report, ReportStatus::InProgress, note: 'Tim lapangan sudah dijadwalkan');

        $this->get("/laporan/{$report->id}")
            ->assertSeeInOrder(['Perkembangan Laporan', 'Laporan dikirim', 'Terverifikasi', 'Diteruskan', 'Dalam Penanganan', 'Tim lapangan sudah dijadwalkan'])
            ->assertDontSee('Menunggu diperiksa moderator.')
            ->assertDontSee('Catatan rahasia untuk instansi');

        $this->actingAs(User::factory()->create())->get("/laporan/{$report->id}")
            ->assertOk()->assertDontSee('Perkembangan Laporan');
    }

    public function test_owner_reads_the_rejection_reason_but_not_the_internal_note(): void
    {
        $me = User::factory()->create();
        $report = $this->report($me);

        $this->actingAs($this->userWithRole('moderator'))->post(route('moderation.reject', $report), [
            'rejection_reason' => 'Foto tidak menunjukkan kerusakan.',
            'moderator_note' => 'Catatan internal moderator',
        ])->assertSessionHasNoErrors();

        $this->actingAs($me);
        foreach (['/laporan/saya', "/laporan/{$report->id}"] as $page) {
            $this->get($page)->assertSee('Foto tidak menunjukkan kerusakan.')->assertDontSee('Catatan internal moderator');
        }
    }
}
