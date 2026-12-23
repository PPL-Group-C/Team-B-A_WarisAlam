<?php

namespace Tests\Feature\Agency;

use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\DamageReport;
use App\Models\ReportStatusPhoto;
use App\Models\User;
use App\Services\ReportStatusService;
use App\Support\ReportPresenter;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/**
 * PBI-27: petugas instansi memperbarui status laporan menjadi Dalam Penanganan
 * atau Selesai, disertai catatan dan foto bukti lapangan.
 */
class UpdateReportStatusTest extends TestCase
{
    use CreatesRoleUsers, RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->officer = $this->userWithRole('instansi', ['name' => 'Petugas BPK Jateng'], ['Jawa Tengah']);
    }

    private function forwarded(string $province = 'Jawa Tengah', ReportStatus $status = ReportStatus::Forwarded): DamageReport
    {
        $site = HeritageSiteFactory::new()->create(['province' => $province]);

        return DamageReportFactory::new()->atSite($site)->create([
            'status' => $status->value,
            'forwarded_province' => $province,
            'forwarded_at' => now()->subHour(),
        ]);
    }

    private function update(DamageReport $report, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->officer)
            ->from('/instansi?report='.$report->id)
            ->post(route('agency.status.update', $report), $data);
    }

    private function photo(string $name = 'bukti.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 800, 600);
    }

    // ---- Alur utama ----------------------------------------------------------

    public function test_officer_marks_forwarded_report_as_in_progress(): void
    {
        $report = $this->forwarded();

        $this->update($report, ['status' => 'in_progress', 'note' => '  Tim lapangan dijadwalkan besok pagi.  '])
            ->assertRedirect(route('agency.index', ['report' => $report->id]))
            ->assertSessionHas('success', 'Laporan '.ReportPresenter::code($report->id).' diperbarui menjadi Dalam Penanganan.');

        $this->assertSame('in_progress', $report->fresh()->status);
        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'from_status' => 'forwarded',
            'to_status' => 'in_progress',
            'changed_by' => $this->officer->id,
            'note' => 'Tim lapangan dijadwalkan besok pagi.',
        ]);
    }

    public function test_in_progress_photos_are_optional_but_stored_when_given(): void
    {
        $report = $this->forwarded();

        $this->update($report, [
            'status' => 'in_progress',
            'note' => 'Pengamanan awal area sudah dipasang.',
            'evidence_photos' => [$this->photo('garis-polisi.jpg')],
        ])->assertSessionHasNoErrors();

        $history = $report->statusHistories()->where('to_status', 'in_progress')->firstOrFail();
        $this->assertCount(1, $history->photos);
        $this->assertSame('garis-polisi.jpg', $history->photos->first()->original_name);
        Storage::disk('public')->assertExists($history->photos->first()->path);
    }

    public function test_officer_resolves_report_with_photo_evidence(): void
    {
        $report = $this->forwarded(status: ReportStatus::InProgress);

        $this->update($report, [
            'status' => 'resolved',
            'note' => 'Coretan sudah dibersihkan tim konservasi.',
            'evidence_photos' => [$this->photo('sesudah-1.jpg'), $this->photo('sesudah-2.png')],
        ])->assertSessionHas('success');

        $this->assertSame('resolved', $report->fresh()->status);

        $history = $report->statusHistories()->where('to_status', 'resolved')->firstOrFail();
        $this->assertSame(2, $history->photos()->count());
        foreach ($history->photos as $photo) {
            $this->assertStringStartsWith("reports/{$report->id}/progress/", $photo->path);
            Storage::disk('public')->assertExists($photo->path);
        }
    }

    public function test_photos_are_attached_to_the_new_history_entry_only(): void
    {
        $report = $this->forwarded();

        $this->update($report, ['status' => 'in_progress', 'note' => 'Tim lapangan sudah dijadwalkan.', 'evidence_photos' => [$this->photo('awal.jpg')]]);
        $this->update($report, ['status' => 'resolved', 'note' => 'Penanganan sudah selesai dilakukan.', 'evidence_photos' => [$this->photo('akhir.jpg')]]);

        $histories = $report->statusHistories()->with('photos')->get()->keyBy(fn ($h) => $h->to_status->value);
        $this->assertSame(['awal.jpg'], $histories['in_progress']->photos->pluck('original_name')->all());
        $this->assertSame(['akhir.jpg'], $histories['resolved']->photos->pluck('original_name')->all());
    }

    public function test_status_change_goes_through_the_status_service_and_fires_event(): void
    {
        Event::fake([ReportStatusChanged::class]);
        $report = $this->forwarded();

        $this->update($report, ['status' => 'in_progress', 'note' => 'Tim lapangan sudah dijadwalkan.']);

        Event::assertDispatched(ReportStatusChanged::class, fn ($e) => $e->report->is($report)
            && $e->to === ReportStatus::InProgress
            && $e->actor?->is($this->officer));
    }

    public function test_admin_can_update_report_in_any_region(): void
    {
        $report = $this->forwarded('Bali');

        $this->update($report, ['status' => 'in_progress', 'note' => 'Ditangani langsung oleh admin pusat.'], $this->userWithRole('admin'))
            ->assertSessionHas('success');

        $this->assertSame('in_progress', $report->fresh()->status);
    }

    public function test_dashboard_filters_are_kept_after_update(): void
    {
        $report = $this->forwarded();

        $this->update($report, [
            'status' => 'in_progress',
            'note' => 'Tim lapangan sudah dijadwalkan.',
            'return_query' => 'status=all&sort=newest&evil=1',
        ])->assertRedirect(route('agency.index', ['status' => 'all', 'sort' => 'newest', 'report' => $report->id]));
    }

    // ---- Validasi ------------------------------------------------------------

    public function test_note_is_required_and_at_least_ten_characters(): void
    {
        $report = $this->forwarded();

        $this->update($report, ['status' => 'in_progress', 'note' => ''])
            ->assertSessionHasErrors(['note' => 'Catatan tindak lanjut wajib diisi.']);
        $this->update($report, ['status' => 'in_progress', 'note' => 'Singkat'])
            ->assertSessionHasErrors(['note' => 'Catatan tindak lanjut minimal 10 karakter.']);
        $this->update($report, ['status' => 'in_progress', 'note' => str_repeat('a', 2001)])
            ->assertSessionHasErrors(['note' => 'Catatan tindak lanjut maksimal 2000 karakter.']);

        $this->assertSame('forwarded', $report->fresh()->status);
    }

    public function test_status_must_be_in_progress_or_resolved(): void
    {
        $report = $this->forwarded();

        $this->update($report, ['note' => 'Catatan tindak lanjut lengkap.'])
            ->assertSessionHasErrors(['status' => 'Status tindak lanjut wajib dipilih.']);

        foreach (['verified', 'rejected', 'pending', 'forwarded', 'selesai'] as $status) {
            $this->update($report, ['status' => $status, 'note' => 'Catatan tindak lanjut lengkap.'])
                ->assertSessionHasErrors(['status' => 'Status tindak lanjut harus Dalam Penanganan atau Selesai.']);
        }

        $this->assertSame('forwarded', $report->fresh()->status);
    }

    public function test_resolving_requires_at_least_one_photo(): void
    {
        $report = $this->forwarded(status: ReportStatus::InProgress);

        $this->update($report, ['status' => 'resolved', 'note' => 'Penanganan sudah selesai dilakukan.'])
            ->assertSessionHasErrors(['evidence_photos' => 'Unggah minimal 1 foto bukti penyelesaian.']);
        $this->update($report, ['status' => 'resolved', 'note' => 'Penanganan sudah selesai dilakukan.', 'evidence_photos' => []])
            ->assertSessionHasErrors(['evidence_photos' => 'Unggah minimal 1 foto bukti penyelesaian.']);

        $this->assertSame('in_progress', $report->fresh()->status);
    }

    public function test_photo_type_size_and_count_are_limited(): void
    {
        $report = $this->forwarded(status: ReportStatus::InProgress);
        $base = ['status' => 'resolved', 'note' => 'Penanganan sudah selesai dilakukan.'];

        $this->update($report, $base + ['evidence_photos' => [UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf')]])
            ->assertSessionHasErrors(['evidence_photos.0' => 'Berkas bukti harus berupa foto.']);
        $this->update($report, $base + ['evidence_photos' => [UploadedFile::fake()->image('animasi.gif')]])
            ->assertSessionHasErrors(['evidence_photos.0' => 'Format foto bukti harus JPG atau PNG.']);
        $this->update($report, $base + ['evidence_photos' => [UploadedFile::fake()->image('besar.jpg')->size(10241)]])
            ->assertSessionHasErrors(['evidence_photos.0' => 'Ukuran tiap foto bukti maksimal 10 MB.']);
        $this->update($report, $base + ['evidence_photos' => array_map(fn ($i) => $this->photo("foto-{$i}.jpg"), range(1, 6))])
            ->assertSessionHasErrors(['evidence_photos' => 'Maksimal 5 foto bukti.']);

        $this->assertSame('in_progress', $report->fresh()->status);
        $this->assertSame(0, ReportStatusPhoto::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ---- Transisi tidak sah --------------------------------------------------

    public function test_forwarded_report_cannot_jump_straight_to_resolved(): void
    {
        $report = $this->forwarded();

        $this->update($report, ['status' => 'resolved', 'note' => 'Langsung ditutup tanpa penanganan.', 'evidence_photos' => [$this->photo()]])
            ->assertSessionHas('error');

        $this->assertSame('forwarded', $report->fresh()->status);
        $this->assertSame(0, ReportStatusPhoto::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_resolved_report_cannot_be_changed_again(): void
    {
        $report = $this->forwarded(status: ReportStatus::Resolved);

        $this->update($report, ['status' => 'in_progress', 'note' => 'Mencoba membuka kembali laporan.'])
            ->assertSessionHas('error');

        $this->assertSame('resolved', $report->fresh()->status);
        $this->assertSame(0, $report->statusHistories()->count());
    }

    public function test_failed_transition_removes_uploaded_files(): void
    {
        $report = $this->forwarded(status: ReportStatus::InProgress);

        // Laporan diselesaikan pihak lain di antara pengecekan dan penyimpanan.
        $this->mock(ReportStatusService::class, function ($mock) {
            $mock->shouldReceive('canTransition')->andReturnTrue();
            $mock->shouldReceive('transitionWithHistory')->andThrow(
                InvalidStatusTransitionException::between('resolved', ReportStatus::Resolved)
            );
        });

        $this->update($report, ['status' => 'resolved', 'note' => 'Penanganan sudah selesai dilakukan.', 'evidence_photos' => [$this->photo()]])
            ->assertSessionHas('error');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, ReportStatusPhoto::count());
    }

    // ---- Hak akses -----------------------------------------------------------

    public function test_officer_cannot_update_report_outside_their_region(): void
    {
        $report = $this->forwarded('Bali');

        $this->update($report, ['status' => 'in_progress', 'note' => 'Mencoba memproses wilayah lain.'])->assertNotFound();

        $this->assertSame('forwarded', $report->fresh()->status);
    }

    public function test_report_not_yet_forwarded_cannot_be_updated(): void
    {
        $site = HeritageSiteFactory::new()->create(['province' => 'Jawa Tengah']);
        $report = DamageReportFactory::new()->atSite($site)->create(['status' => 'verified']);

        $this->update($report, ['status' => 'in_progress', 'note' => 'Mencoba memproses laporan.'])->assertNotFound();

        $this->assertSame('verified', $report->fresh()->status);
    }

    public function test_only_active_agency_officers_or_admin_may_update(): void
    {
        $report = $this->forwarded();
        $data = ['status' => 'in_progress', 'note' => 'Tim lapangan sudah dijadwalkan.'];

        $this->post(route('agency.status.update', $report), $data)->assertForbidden();
        $this->update($report, $data, User::factory()->create())->assertForbidden();
        $this->update($report, $data, $this->userWithRole('moderator'))->assertForbidden();
        $this->update($report, $data, $this->userWithRole('instansi', ['is_active' => false], ['Jawa Tengah']))->assertForbidden();

        $this->assertSame('forwarded', $report->fresh()->status);
    }

    // ---- Tampilan ------------------------------------------------------------

    public function test_form_shows_the_next_allowed_status(): void
    {
        $forwarded = $this->forwarded();
        $inProgress = $this->forwarded(status: ReportStatus::InProgress);
        $resolved = $this->forwarded(status: ReportStatus::Resolved);

        $this->actingAs($this->officer)->get('/instansi?report='.$forwarded->id)
            ->assertSee('Perbarui Status Laporan')->assertSee('Tandai Dalam Penanganan')->assertSee('(opsional)')
            ->assertSee('Catatan ini akan tampil di halaman publik laporan. Jangan isi informasi internal.');
        $this->actingAs($this->officer)->get('/instansi?report='.$inProgress->id)
            ->assertSee('Tandai Selesai')->assertSee('minimal 1 foto bukti');
        $this->actingAs($this->officer)->get('/instansi?status=all&report='.$resolved->id)
            ->assertDontSee('Perbarui Status Laporan')
            ->assertSee('Penanganan laporan ini telah selesai dan tidak dapat diubah lagi.');
    }

    public function test_history_shows_note_officer_and_evidence_photos(): void
    {
        $report = $this->forwarded(status: ReportStatus::InProgress);

        $this->update($report, [
            'status' => 'resolved',
            'note' => 'Coretan sudah dibersihkan tim konservasi.',
            'evidence_photos' => [$this->photo('sesudah.jpg')],
        ]);

        $this->actingAs($this->officer)->get('/instansi?status=all&report='.$report->id)
            ->assertOk()
            ->assertSee('Riwayat Status')
            ->assertSee('Coretan sudah dibersihkan tim konservasi.')
            ->assertSee('Petugas BPK Jateng')
            ->assertSee('data-testid="history-photos"', false);
    }

    // ---- Service -------------------------------------------------------------

    public function test_transition_with_history_returns_the_created_entry(): void
    {
        $report = $this->forwarded();

        $history = app(ReportStatusService::class)
            ->transitionWithHistory($report, ReportStatus::InProgress, $this->officer, '  Catatan petugas.  ');

        $this->assertTrue($history->exists);
        $this->assertSame($report->id, $history->report_id);
        $this->assertSame(ReportStatus::InProgress, $history->to_status);
        $this->assertSame('Catatan petugas.', $history->note);
        $this->assertSame('in_progress', $report->status, 'instance pemanggil ikut tersinkron');
    }
}
