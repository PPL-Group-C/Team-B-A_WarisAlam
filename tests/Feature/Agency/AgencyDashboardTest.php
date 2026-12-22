<?php

namespace Tests\Feature\Agency;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/**
 * PBI-26: petugas instansi melihat dan memfilter laporan yang diteruskan ke
 * wilayahnya, diurutkan otomatis dari yang paling mendesak.
 */
class AgencyDashboardTest extends TestCase
{
    use CreatesRoleUsers, RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officer = $this->userWithRole('instansi', ['name' => 'Petugas BPK Jateng'], ['Jawa Tengah']);
    }

    private function forwarded(string $province, array $attributes = [], ReportStatus $status = ReportStatus::Forwarded, int $hoursAgo = 1): DamageReport
    {
        $site = HeritageSiteFactory::new()->create(['province' => $province] + array_intersect_key($attributes, ['name' => 1]));

        return DamageReportFactory::new()->atSite($site)->submittedAt(now()->subHours($hoursAgo))->create(array_merge([
            'status' => $status->value,
            'severity' => 3,
            'forwarded_province' => $province,
            'forwarded_at' => now()->subHours($hoursAgo),
        ], array_diff_key($attributes, ['name' => 1])));
    }

    private function listed(string $query = '', ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->officer)->get('/instansi'.$query)
            ->assertOk()
            ->viewData('reports')->pluck('id')->all();
    }

    // ---- Akses -------------------------------------------------------------

    public function test_officer_can_open_the_dashboard(): void
    {
        $this->actingAs($this->officer)->get('/instansi')
            ->assertOk()
            ->assertSee('Dasbor Laporan Wilayah')
            ->assertSee('Wilayah: Jawa Tengah')
            ->assertSee('Petugas Instansi');
    }

    public function test_only_agency_role_or_admin_may_open_it(): void
    {
        $this->get('/instansi')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/instansi')->assertForbidden();
        $this->actingAs($this->userWithRole('moderator'))->get('/instansi')->assertForbidden();
        $this->actingAs($this->userWithRole('instansi', ['is_active' => false], ['Jawa Tengah']))->get('/instansi')->assertForbidden();
        $this->actingAs($this->userWithRole('admin'))->get('/instansi')->assertOk()->assertSee('Wilayah: Semua provinsi');
    }

    // ---- Wilayah -----------------------------------------------------------

    public function test_officer_only_sees_reports_forwarded_to_their_region(): void
    {
        $mine = $this->forwarded('Jawa Tengah');
        $other = $this->forwarded('Bali');
        $verifiedOnly = DamageReportFactory::new()->status(ReportStatus::Verified)->create(['forwarded_province' => null]);
        $pending = DamageReportFactory::new()->create();

        $this->assertSame([$mine->id], $this->listed());

        // Laporan wilayah lain tidak dapat dibuka langsung lewat URL.
        $this->actingAs($this->officer)->get('/instansi?report='.$other->id)->assertNotFound();
        $this->get('/instansi?report='.$verifiedOnly->id)->assertNotFound();
        $this->get('/instansi?report='.$pending->id)->assertNotFound();
    }

    public function test_officer_with_several_provinces_sees_all_and_can_filter_one(): void
    {
        $officer = $this->userWithRole('instansi', [], ['DI Yogyakarta', 'Jawa Tengah']);
        $jateng = $this->forwarded('Jawa Tengah', [], ReportStatus::Forwarded, 2);
        $diy = $this->forwarded('DI Yogyakarta', [], ReportStatus::Forwarded, 1);
        $this->forwarded('Bali');

        $this->assertEqualsCanonicalizing([$jateng->id, $diy->id], $this->listed('', $officer));
        $this->assertSame([$diy->id], $this->listed('?province=DI+Yogyakarta', $officer));
        $this->assertSame([], $this->listed('?province=Bali', $officer), 'Provinsi di luar wilayah tugas tidak menampilkan apa pun.');
    }

    public function test_province_match_ignores_case(): void
    {
        $report = $this->forwarded('jawa tengah');

        $this->assertSame([$report->id], $this->listed());
    }

    public function test_officer_without_region_sees_a_notice(): void
    {
        $this->forwarded('Jawa Tengah');

        $this->actingAs($this->userWithRole('instansi'))->get('/instansi')
            ->assertOk()
            ->assertSee('Akun Anda belum ditetapkan ke provinsi mana pun')
            ->assertViewHas('reports', fn ($reports) => $reports->total() === 0);
    }

    // ---- Filter ------------------------------------------------------------

    public function test_default_status_shows_reports_that_still_need_follow_up(): void
    {
        $forwarded = $this->forwarded('Jawa Tengah', [], ReportStatus::Forwarded, 3);
        $handling = $this->forwarded('Jawa Tengah', [], ReportStatus::InProgress, 2);
        $done = $this->forwarded('Jawa Tengah', [], ReportStatus::Resolved, 1);

        $this->assertEqualsCanonicalizing([$forwarded->id, $handling->id], $this->listed());
        $this->assertSame([$handling->id], $this->listed('?status=in_progress'));
        $this->assertSame([$done->id], $this->listed('?status=resolved'));
        $this->assertEqualsCanonicalizing([$forwarded->id, $handling->id, $done->id], $this->listed('?status=all'));
    }

    public function test_filter_by_category_severity_and_search(): void
    {
        $vandal = $this->forwarded('Jawa Tengah', ['name' => 'Candi Borobudur', 'category' => DamageCategory::Vandalism, 'severity' => 4]);
        $waste = $this->forwarded('Jawa Tengah', ['name' => 'Candi Mendut', 'category' => DamageCategory::Waste, 'severity' => 2]);

        $this->assertSame([$vandal->id], $this->listed('?category=vandalism'));
        $this->assertSame([$waste->id], $this->listed('?severity=2'));
        $this->assertSame([$waste->id], $this->listed('?q=Mendut'));
        $this->assertSame([$vandal->id], $this->listed('?q='.urlencode('#REP-'.str_pad((string) $vandal->id, 4, '0', STR_PAD_LEFT))));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->officer)->get('/instansi?status=rejected')->assertSessionHasErrors('status');
        $this->get('/instansi?severity=9')->assertSessionHasErrors('severity');
        $this->get('/instansi?sort=random')->assertSessionHasErrors('sort');
    }

    // ---- Urutan prioritas --------------------------------------------------

    public function test_reports_are_sorted_by_priority_by_default(): void
    {
        $minor = $this->forwarded('Jawa Tengah', ['severity' => 1], ReportStatus::Forwarded, 1);
        $critical = $this->forwarded('Jawa Tengah', ['severity' => 5], ReportStatus::Forwarded, 1);
        $medium = $this->forwarded('Jawa Tengah', ['severity' => 3], ReportStatus::InProgress, 1);

        $response = $this->actingAs($this->officer)->get('/instansi')->assertOk();

        $this->assertSame([$critical->id, $medium->id, $minor->id], $response->viewData('reports')->pluck('id')->all());
        $this->assertSame($critical->id, $response->viewData('selected')->id, 'Laporan paling mendesak terpilih otomatis.');
        $response->assertSee('Urutan: Prioritas tertinggi (otomatis)')
            ->assertSee('data-priority="high"', false)
            ->assertSee('data-priority="low"', false);
    }

    public function test_other_sorts(): void
    {
        $older = $this->forwarded('Jawa Tengah', ['severity' => 5], ReportStatus::Forwarded, 5);
        $newer = $this->forwarded('Jawa Tengah', ['severity' => 2], ReportStatus::Forwarded, 1);

        $this->assertSame([$newer->id, $older->id], $this->listed('?sort=newest'));
        $this->assertSame([$older->id, $newer->id], $this->listed('?sort=severity'));
    }

    // ---- Detail & statistik ------------------------------------------------

    public function test_detail_shows_report_information_for_follow_up(): void
    {
        $report = $this->forwarded('Jawa Tengah', [
            'name' => 'Candi Borobudur',
            'description' => 'Retakan pada stupa teras ketiga.',
            'moderator_note' => 'Mohon diperiksa tim pemugaran.',
        ]);

        $this->actingAs($this->officer)->get('/instansi?report='.$report->id)
            ->assertOk()
            ->assertSee('Candi Borobudur')
            ->assertSee('Retakan pada stupa teras ketiga.')
            ->assertSee('Catatan Moderator untuk Instansi')
            ->assertSee('Mohon diperiksa tim pemugaran.')
            ->assertSee('Status: Diteruskan');
    }

    public function test_officer_sees_an_anonymous_reporter_with_a_marker(): void
    {
        $report = $this->forwarded('Jawa Tengah', ['is_anonymous' => true]);

        $this->actingAs($this->officer)->get('/instansi?report='.$report->id)
            ->assertSee($report->user->name.' (Anonim)');
    }

    public function test_officer_can_finish_a_report_from_the_status_form(): void
    {
        Storage::fake('public');
        $report = $this->forwarded('Jawa Tengah');
        $this->actingAs($this->officer)->get('/instansi?report='.$report->id)->assertOk()->assertSee('Tandai Dalam Penanganan');

        $this->post(route('agency.status.update', $report), ['status' => 'in_progress', 'note' => 'Tim lapangan sudah dijadwalkan.']);
        $this->get('/instansi?report='.$report->id)->assertOk()->assertSee('Tandai Selesai')->assertSee('dan tidak dapat diubah lagi.');

        $this->post(route('agency.status.update', $report), [
            'status' => 'resolved', 'note' => 'Pembersihan coretan sudah selesai.', 'evidence_photos' => [UploadedFile::fake()->image('bukti.jpg')],
        ]);
        $this->get('/instansi?status=all&report='.$report->id)->assertOk()->assertSee('Penanganan laporan ini telah selesai');
        $this->assertSame('resolved', $report->fresh()->status);
    }

    public function test_stats_count_only_the_officers_region(): void
    {
        $this->forwarded('Jawa Tengah', ['severity' => 5]);
        $this->forwarded('Jawa Tengah', ['severity' => 1]);
        $this->forwarded('Jawa Tengah', [], ReportStatus::InProgress);
        $this->forwarded('Jawa Tengah', [], ReportStatus::Resolved);
        $this->forwarded('Bali', ['severity' => 5]);

        $stats = $this->actingAs($this->officer)->get('/instansi')->viewData('stats');

        $this->assertSame(['forwarded' => 2, 'in_progress' => 1, 'resolved' => 1, 'high_priority' => 1], $stats);
    }

    public function test_list_does_not_run_a_query_per_report(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->officer)->get('/instansi')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->forwarded('Jawa Tengah');
        $this->actingAs($this->officer)->get('/instansi'); // pemanasan: cache role & permission
        $few = $count();

        foreach (range(1, 6) as $i) {
            $this->forwarded('Jawa Tengah');
        }

        $this->assertSame($few, $count());
    }
}
