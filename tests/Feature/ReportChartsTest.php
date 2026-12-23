<?php

namespace Tests\Feature;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\ReportsByCategoryChart;
use App\Filament\Widgets\ReportsByMonthChart;
use App\Filament\Widgets\ReportsByRegionChart;
use App\Filament\Widgets\ReportStatsOverviewWidget;
use App\Models\User;
use App\Services\ReportStatisticsService;
use Carbon\CarbonImmutable;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportChartsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['superadmin', 'admin', 'instansi', 'moderator', 'warga'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function makeUser(string $role, bool $active = true, array $provinces = []): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);

        foreach ($provinces as $province) {
            $user->provinces()->create(['province' => $province]);
        }

        return $user->fresh();
    }

    public function test_authorized_admin_and_agency_can_open_dashboard_and_widgets(): void
    {
        $admin = $this->makeUser('admin');
        $agency = $this->makeUser('instansi', true, ['Jawa Barat']);

        $this->actingAs($admin)
            ->get('/admin/statistik')
            ->assertOk()
            ->assertSee('Dasbor Statistik Laporan')
            ->assertSee('Laporan Berdasarkan Kategori')
            ->assertSee('Tren Laporan Bulanan')
            ->assertSee('Distribusi Laporan per Wilayah');

        $this->actingAs($agency)
            ->get('/admin/statistik')
            ->assertOk()
            ->assertSee('Cakupan Yurisdiksi Agency: Jawa Barat')
            ->assertSee('Distribusi Laporan per Wilayah (Yurisdiksi Anda)');

        // Agency tetap tidak boleh mengakses manajemen pengguna
        $this->actingAs($agency)
            ->get('/admin/users')
            ->assertForbidden();

        // Dashboard filter tampering lewat Livewire set() dibersihkan backend
        $this->actingAs($agency);
        Livewire::test(Dashboard::class)
            ->set('filters.province', 'Bali')
            ->assertSet('filters.province', null);
    }

    public function test_unauthorized_roles_and_inactive_users_cannot_access_dashboard_or_endpoint(): void
    {
        $warga = $this->makeUser('warga');
        $moderator = $this->makeUser('moderator');
        $inactiveAdmin = $this->makeUser('admin', false);
        $inactiveAgency = $this->makeUser('instansi', false, ['Jawa Barat']);

        // Guest
        $this->get('/admin/statistik')->assertRedirect('/admin/login');
        $this->getJson('/admin/report-charts/data')->assertUnauthorized();

        foreach ([$warga, $moderator, $inactiveAdmin, $inactiveAgency] as $user) {
            $this->actingAs($user)->get('/admin/statistik')->assertForbidden();
            $this->actingAs($user)->getJson('/admin/report-charts/data')->assertForbidden();
            $this->assertFalse($user->can('view-report-statistics'));
        }
    }

    public function test_category_aggregation_counts_stored_categories_and_excludes_drafts(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $admin = $this->makeUser('admin');
        $site = HeritageSiteFactory::new()->create(['province' => 'Jawa Tengah']);

        DamageReportFactory::new()->count(3)->atSite($site)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Pending->value,
        ])->submittedAt(now()->subDays(5))->create();

        DamageReportFactory::new()->count(2)->atSite($site)->state([
            'category' => DamageCategory::Waste,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(now()->subDays(3))->create();

        DamageReportFactory::new()->atSite($site)->state([
            'category' => DamageCategory::PhysicalDamage,
            'status' => ReportStatus::Rejected->value,
        ])->submittedAt(now()->subDays(2))->create();

        // Draft tidak boleh dihitung dalam statistik laporan masuk
        DamageReportFactory::new()->atSite($site)->state([
            'category' => DamageCategory::Other,
            'status' => 'draft',
            'submitted_at' => null,
        ])->create();

        $response = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data')
            ->assertOk();

        $response->assertJsonPath('summary.total_reports', 6);
        $response->assertJsonPath('summary.top_category.label', DamageCategory::Vandalism->label());
        $response->assertJsonPath('summary.top_category.count', 3);
        $response->assertJsonPath('charts.category.labels', [
            DamageCategory::Vandalism->label(),
            DamageCategory::Waste->label(),
            DamageCategory::PhysicalDamage->label(),
        ]);
        $response->assertJsonPath('charts.category.values', [3, 2, 1]);

        CarbonImmutable::setTestNow();
    }

    public function test_monthly_aggregation_groups_by_calendar_month_and_respects_period_ranges(): void
    {
        $tz = config('app.timezone');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', $tz));

        $admin = $this->makeUser('admin');
        $site = HeritageSiteFactory::new()->create(['province' => 'DI Yogyakarta']);

        // 2 laporan di Okt 2026, 1 di Des 2026, 1 di Feb 2026, 1 di Des 2025 (di luar 12 bulan terakhir: Jan-Des 2026)
        DamageReportFactory::new()->count(2)->atSite($site)->submittedAt(CarbonImmutable::parse('2026-10-10 09:00:00', $tz))->create();
        DamageReportFactory::new()->count(1)->atSite($site)->submittedAt(CarbonImmutable::parse('2026-12-05 09:00:00', $tz))->create();
        DamageReportFactory::new()->count(1)->atSite($site)->submittedAt(CarbonImmutable::parse('2026-02-20 09:00:00', $tz))->create();
        DamageReportFactory::new()->count(1)->atSite($site)->submittedAt(CarbonImmutable::parse('2025-12-20 09:00:00', $tz))->create();

        // Default 12_months (Jan 2026 .. Dec 2026) -> 4 laporan
        $resp12 = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?period=12_months')
            ->assertOk();

        $resp12->assertJsonPath('charts.monthly.total', 4);
        $this->assertCount(12, $resp12->json('charts.monthly.keys'));
        $this->assertSame('2026-01', $resp12->json('charts.monthly.keys.0'));
        $this->assertSame('2026-12', $resp12->json('charts.monthly.keys.11'));

        $keys12 = $resp12->json('charts.monthly.keys');
        $values12 = $resp12->json('charts.monthly.values');
        $mapped12 = array_combine($keys12, $values12);
        $this->assertSame(1, $mapped12['2026-02']);
        $this->assertSame(2, $mapped12['2026-10']);
        $this->assertSame(1, $mapped12['2026-12']);
        $this->assertSame(0, $mapped12['2026-11']);

        // 6_months (Jul 2026 .. Dec 2026) -> 3 laporan
        $resp6 = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?period=6_months')
            ->assertOk();
        $resp6->assertJsonPath('charts.monthly.total', 3);
        $this->assertCount(6, $resp6->json('charts.monthly.keys'));

        // Custom range (Okt .. Nov 2026) -> 2 laporan
        $respCustom = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?period=custom&start_date=2026-10-01&end_date=2026-11-30')
            ->assertOk();
        $respCustom->assertJsonPath('charts.monthly.total', 2);
        $respCustom->assertJsonPath('charts.monthly.keys', ['2026-10', '2026-11']);
        $respCustom->assertJsonPath('charts.monthly.values', [2, 0]);

        // All period -> 5 laporan (termasuk Des 2025)
        $respAll = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?period=all')
            ->assertOk();
        $respAll->assertJsonPath('charts.monthly.total', 5);
        $this->assertSame('2025-12', $respAll->json('charts.monthly.keys.0'));

        CarbonImmutable::setTestNow();
    }

    public function test_admin_sees_all_regions_including_unknown_province_without_misallocation(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $admin = $this->makeUser('admin');
        $superAdmin = $this->makeUser('superadmin');

        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $jateng = HeritageSiteFactory::new()->create(['province' => 'Jawa Tengah']);
        $unknown = HeritageSiteFactory::new()->create(['province' => null]);

        DamageReportFactory::new()->count(4)->atSite($jabar)->submittedAt(now()->subDays(1))->create();
        DamageReportFactory::new()->count(2)->atSite($jateng)->submittedAt(now()->subDays(1))->create();
        DamageReportFactory::new()->count(1)->atSite($unknown)->submittedAt(now()->subDays(1))->create();

        foreach ([$admin, $superAdmin] as $user) {
            $resp = $this->actingAs($user)
                ->getJson('/admin/report-charts/data')
                ->assertOk();

            $resp->assertJsonPath('summary.total_reports', 7);
            $resp->assertJsonPath('summary.regions_count', 3);
            $resp->assertJsonPath('charts.region.labels', [
                'Jawa Barat',
                'Jawa Tengah',
                ReportStatisticsService::UNKNOWN_PROVINCE_LABEL,
            ]);
            $resp->assertJsonPath('charts.region.values', [4, 2, 1]);
        }

        CarbonImmutable::setTestNow();
    }

    public function test_agency_is_strictly_scoped_to_assigned_provinces_and_cannot_bypass_via_parameters(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $agency = $this->makeUser('instansi', true, ['Jawa Barat']);
        $agencyNoProvince = $this->makeUser('instansi', true, []);

        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $bali = HeritageSiteFactory::new()->create(['province' => 'Bali']);
        $unknown = HeritageSiteFactory::new()->create(['province' => null]);

        DamageReportFactory::new()->count(3)->atSite($jabar)->state(['category' => DamageCategory::Waste])->submittedAt(now()->subDays(1))->create();
        DamageReportFactory::new()->count(5)->atSite($bali)->state(['category' => DamageCategory::Vandalism])->submittedAt(now()->subDays(1))->create();
        DamageReportFactory::new()->count(2)->atSite($unknown)->state(['category' => DamageCategory::Other])->submittedAt(now()->subDays(1))->create();

        // Agency hanya melihat Jawa Barat (3 laporan)
        $resp = $this->actingAs($agency)
            ->getJson('/admin/report-charts/data')
            ->assertOk();

        $resp->assertJsonPath('summary.total_reports', 3);
        $resp->assertJsonPath('charts.region.labels', ['Jawa Barat']);
        $resp->assertJsonPath('charts.region.values', [3]);
        $resp->assertJsonPath('charts.category.labels', [DamageCategory::Waste->label()]);
        $resp->assertJsonPath('charts.category.values', [3]);

        // Direct request ke provinsi lain atau unknown harus ditolak 403
        $this->actingAs($agency)
            ->getJson('/admin/report-charts/data?province=Bali')
            ->assertForbidden();

        $this->actingAs($agency)
            ->getJson('/admin/report-charts/data?province='.ReportStatisticsService::UNKNOWN_PROVINCE_KEY)
            ->assertForbidden();

        // URL tampering pada Filament Dashboard tidak membocorkan data Bali
        $this->actingAs($agency)
            ->get('/admin/statistik?filters[province]=Bali')
            ->assertOk()
            ->assertDontSee('Bali');

        // Livewire widget langsung dengan pageFilters provinsi lain juga mengembalikan kosong
        $this->actingAs($agency);
        Livewire::test(ReportsByRegionChart::class, ['pageFilters' => ['province' => 'Bali']])
            ->assertSet('dataChecksum', md5(json_encode([])))
            ->assertSee('Belum ada data laporan per wilayah');

        Livewire::test(ReportsByCategoryChart::class, ['pageFilters' => ['province' => 'Bali']])
            ->assertSet('dataChecksum', md5(json_encode([])))
            ->assertSee('Belum ada data laporan untuk kategori');

        // Agency tanpa penugasan provinsi mendapat 0 laporan & empty state
        $this->actingAs($agencyNoProvince)
            ->getJson('/admin/report-charts/data')
            ->assertOk()
            ->assertJsonPath('summary.total_reports', 0)
            ->assertJsonPath('charts.region.labels', []);

        CarbonImmutable::setTestNow();
    }

    public function test_empty_state_when_no_data_exists_or_filter_matches_nothing(): void
    {
        $admin = $this->makeUser('admin');

        // Database benar-benar kosong
        $this->actingAs($admin)
            ->getJson('/admin/report-charts/data')
            ->assertOk()
            ->assertJsonPath('summary.total_reports', 0)
            ->assertJsonPath('charts.category.labels', [])
            ->assertJsonPath('charts.monthly.labels', [])
            ->assertJsonPath('charts.region.labels', []);

        $this->actingAs($admin);

        Livewire::test(ReportsByCategoryChart::class)
            ->assertSee('Belum ada data laporan untuk kategori');

        Livewire::test(ReportsByMonthChart::class)
            ->assertSee('Belum ada tren laporan bulanan');

        Livewire::test(ReportsByRegionChart::class)
            ->assertSee('Belum ada data laporan per wilayah');

        // Ada data di Vandalism, tapi filter status 'resolved' kosong
        $site = HeritageSiteFactory::new()->create(['province' => 'Jambi']);
        DamageReportFactory::new()->atSite($site)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Pending->value,
        ])->submittedAt(now())->create();

        Livewire::test(ReportsByCategoryChart::class, [
            'pageFilters' => ['status' => ReportStatus::Resolved->value],
        ])->assertSee('Belum ada data laporan untuk kategori');
    }

    public function test_filters_are_consistent_across_summary_api_and_livewire_widgets(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $admin = $this->makeUser('admin');
        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $jatim = HeritageSiteFactory::new()->create(['province' => 'Jawa Timur']);

        DamageReportFactory::new()->count(2)->atSite($jabar)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(now()->subDays(2))->create();

        DamageReportFactory::new()->count(1)->atSite($jabar)->state([
            'category' => DamageCategory::Waste,
            'status' => ReportStatus::Pending->value,
        ])->submittedAt(now()->subDays(2))->create();

        DamageReportFactory::new()->count(4)->atSite($jatim)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(now()->subDays(2))->create();

        $filters = [
            'period' => ReportStatisticsService::PERIOD_30_DAYS,
            'province' => 'Jawa Barat',
            'status' => ReportStatisticsService::STATUS_VERIFIED_GROUP,
        ];

        $service = app(ReportStatisticsService::class);
        $expectedCategory = $service->byCategory($admin, $filters);
        $expectedMonthly = $service->byMonth($admin, $filters);
        $expectedRegion = $service->byRegion($admin, $filters);

        $apiResp = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?'.http_build_query($filters))
            ->assertOk();

        $apiResp->assertJsonPath('summary.total_reports', 2);
        $apiResp->assertJsonPath('charts.category', $expectedCategory);
        $apiResp->assertJsonPath('charts.monthly', $expectedMonthly);
        $apiResp->assertJsonPath('charts.region', $expectedRegion);

        $this->actingAs($admin);

        Livewire::test(ReportStatsOverviewWidget::class, ['pageFilters' => $filters])
            ->assertSee('2')
            ->assertSee(DamageCategory::Vandalism->label());

        Livewire::test(ReportsByCategoryChart::class, ['pageFilters' => $filters])
            ->assertDontSee('Belum ada data laporan untuk kategori')
            ->assertSee(DamageCategory::Vandalism->label())
            ->assertSet('dataChecksum', md5(json_encode([
                'datasets' => [[
                    'label' => 'Jumlah Laporan',
                    'data' => [2],
                    'backgroundColor' => ['#05452b'],
                    'borderColor' => ['#05452b'],
                    'borderRadius' => 6,
                ]],
                'labels' => [DamageCategory::Vandalism->label()],
            ])));

        Livewire::test(ReportsByMonthChart::class, ['pageFilters' => $filters])
            ->assertDontSee('Belum ada tren laporan bulanan')
            ->assertSet('dataChecksum', md5(json_encode([
                'datasets' => [[
                    'label' => 'Laporan Masuk',
                    'data' => [0, 2],
                    'borderColor' => '#05452b',
                    'backgroundColor' => 'rgba(5, 69, 43, 0.14)',
                    'pointBackgroundColor' => '#05452b',
                    'fill' => true,
                    'tension' => 0.3,
                ]],
                'labels' => $expectedMonthly['labels'],
            ])));

        Livewire::test(ReportsByRegionChart::class, ['pageFilters' => $filters])
            ->assertDontSee('Belum ada data laporan per wilayah')
            ->assertSet('dataChecksum', md5(json_encode([
                'datasets' => [[
                    'label' => 'Jumlah Laporan',
                    'data' => [2],
                    'backgroundColor' => '#047857',
                    'borderColor' => '#065f46',
                    'borderRadius' => 6,
                ]],
                'labels' => ['Jawa Barat'],
            ])));

        // Filter kategori ikut menyelaraskan grafik wilayah dan bulanan
        $categoryFilters = [
            'period' => ReportStatisticsService::PERIOD_30_DAYS,
            'category' => DamageCategory::Waste->value,
        ];
        $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?'.http_build_query($categoryFilters))
            ->assertOk()
            ->assertJsonPath('summary.total_reports', 1)
            ->assertJsonPath('charts.region.labels', ['Jawa Barat'])
            ->assertJsonPath('charts.region.values', [1]);

        // Dashboard filter reactivity
        Livewire::test(Dashboard::class)
            ->set('filters.province', 'Jawa Barat')
            ->set('filters.status', ReportStatisticsService::STATUS_VERIFIED_GROUP)
            ->assertSet('filters.province', 'Jawa Barat');

        CarbonImmutable::setTestNow();
    }

    public function test_agency_with_multiple_provinces_can_filter_within_jurisdiction_only(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $agency = $this->makeUser('instansi', true, ['Jawa Barat', 'DKI Jakarta']);

        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $jakarta = HeritageSiteFactory::new()->create(['province' => 'DKI Jakarta']);
        $jatim = HeritageSiteFactory::new()->create(['province' => 'Jawa Timur']);

        DamageReportFactory::new()->count(2)->atSite($jabar)->submittedAt(now()->subDays(1))->create();
        DamageReportFactory::new()->count(1)->atSite($jakarta)->submittedAt(now()->subDays(1))->create();
        DamageReportFactory::new()->count(5)->atSite($jatim)->submittedAt(now()->subDays(1))->create();

        $this->actingAs($agency)
            ->getJson('/admin/report-charts/data')
            ->assertOk()
            ->assertJsonPath('summary.total_reports', 3)
            ->assertJsonPath('charts.region.labels', ['Jawa Barat', 'DKI Jakarta'])
            ->assertJsonPath('charts.region.values', [2, 1]);

        $this->actingAs($agency)
            ->getJson('/admin/report-charts/data?province=DKI+Jakarta')
            ->assertOk()
            ->assertJsonPath('summary.total_reports', 1)
            ->assertJsonPath('charts.region.labels', ['DKI Jakarta'])
            ->assertJsonPath('charts.region.values', [1]);

        $this->actingAs($agency)
            ->getJson('/admin/report-charts/data?province=Jawa+Timur')
            ->assertForbidden();

        CarbonImmutable::setTestNow();
    }

    public function test_charts_payload_never_exposes_reporter_personal_data(): void
    {
        $reporter = User::factory()->create([
            'name' => 'Pelapor Rahasia',
            'email' => 'rahasia@warisalam.test',
        ]);
        $admin = $this->makeUser('admin');
        $site = HeritageSiteFactory::new()->create(['province' => 'Bali']);

        DamageReportFactory::new()->atSite($site)->state([
            'user_id' => $reporter->id,
            'is_anonymous' => true,
            'status' => ReportStatus::Pending->value,
        ])->submittedAt(now())->create();

        $resp = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data')
            ->assertOk();

        $json = json_encode($resp->json());
        $this->assertStringNotContainsString('Pelapor Rahasia', $json);
        $this->assertStringNotContainsString('rahasia@warisalam.test', $json);
        $this->assertStringNotContainsString('"user_id"', $json);
    }
}
