<?php

namespace Tests\Feature;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Filament\Widgets\RegionalStatisticsWidget;
use App\Models\User;
use App\Services\ReportStatisticsService;
use Carbon\CarbonImmutable;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegionalStatisticsTest extends TestCase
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

    public function test_admin_sees_all_relevant_regions_including_zero_report_provinces_and_breakdowns(): void
    {
        $tz = config('app.timezone');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', $tz));

        $admin = $this->makeUser('admin');
        $superAdmin = $this->makeUser('superadmin');

        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $bali = HeritageSiteFactory::new()->create(['province' => 'Bali']);
        $aceh = HeritageSiteFactory::new()->create(['province' => 'Aceh']); // 0 laporan

        DamageReportFactory::new()->count(2)->atSite($jabar)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(CarbonImmutable::parse('2026-11-10 09:00:00', $tz))->create();

        DamageReportFactory::new()->atSite($jabar)->state([
            'category' => DamageCategory::Waste,
            'status' => ReportStatus::Pending->value,
        ])->submittedAt(CarbonImmutable::parse('2026-12-05 09:00:00', $tz))->create();

        DamageReportFactory::new()->atSite($bali)->state([
            'category' => DamageCategory::PhysicalDamage,
            'status' => ReportStatus::Rejected->value,
        ])->submittedAt(CarbonImmutable::parse('2026-12-08 09:00:00', $tz))->create();

        // Draft tidak ikut dihitung
        DamageReportFactory::new()->atSite($aceh)->state([
            'status' => 'draft',
            'submitted_at' => null,
        ])->create();

        foreach ([$admin, $superAdmin] as $user) {
            $resp = $this->actingAs($user)
                ->getJson('/admin/regional-statistics/data')
                ->assertOk();

            $resp->assertJsonPath('summary.total_reports', 4);
            $resp->assertJsonPath('summary.total_regions', 3);
            $resp->assertJsonPath('summary.regions_with_reports', 2);
            $resp->assertJsonPath('summary.regions_without_reports', 1);

            $regions = collect($resp->json('regions'))->keyBy('region_key');

            $this->assertSame(3, $regions['Jawa Barat']['total_reports']);
            $this->assertSame(2, $regions['Jawa Barat']['verified_reports']);
            $this->assertSame(1, $regions['Jawa Barat']['pending_reports']);
            $this->assertSame(0, $regions['Jawa Barat']['rejected_reports']);
            $this->assertSame(DamageCategory::Vandalism->label(), $regions['Jawa Barat']['top_category']['label']);
            $this->assertCount(2, $regions['Jawa Barat']['months']);

            $this->assertSame(1, $regions['Bali']['total_reports']);
            $this->assertSame(1, $regions['Bali']['rejected_reports']);

            // Provinsi tanpa laporan tetap tampil dengan 0
            $this->assertSame(0, $regions['Aceh']['total_reports']);
            $this->assertFalse($regions['Aceh']['has_reports']);
        }

        $this->actingAs($admin);
        Livewire::test(RegionalStatisticsWidget::class)
            ->assertSee('Jawa Barat')
            ->assertSee('Bali')
            ->assertSee('Aceh')
            ->assertSee('Belum ada laporan')
            ->set('reportPresenceFilter', 'without_reports')
            ->assertSee('Aceh')
            ->assertDontSee('Jawa Barat');

        CarbonImmutable::setTestNow();
    }

    public function test_reports_without_known_province_are_never_allocated_to_other_provinces(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $admin = $this->makeUser('admin');
        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $unknownNull = HeritageSiteFactory::new()->create(['province' => null, 'city' => 'Bandung']);
        $unknownBlank = HeritageSiteFactory::new()->create(['province' => '   ']);

        DamageReportFactory::new()->count(2)->atSite($jabar)->submittedAt(now()->subDay())->create();
        DamageReportFactory::new()->count(2)->atSite($unknownNull)->submittedAt(now()->subDay())->create();
        DamageReportFactory::new()->count(1)->atSite($unknownBlank)->submittedAt(now()->subDay())->create();

        $resp = $this->actingAs($admin)
            ->getJson('/admin/regional-statistics/data')
            ->assertOk();

        $resp->assertJsonPath('summary.total_reports', 5);
        $resp->assertJsonPath('summary.unknown_province_reports', 3);

        $regions = collect($resp->json('regions'))->keyBy('region_key');
        // Jawa Barat tidak boleh ketambahan laporan dari unknownNull (walau city='Bandung')
        $this->assertSame(2, $regions['Jawa Barat']['total_reports']);
        $this->assertSame(3, $regions[ReportStatisticsService::UNKNOWN_PROVINCE_KEY]['total_reports']);
        $this->assertTrue($regions[ReportStatisticsService::UNKNOWN_PROVINCE_KEY]['is_unknown']);
        $this->assertSame(
            ReportStatisticsService::UNKNOWN_PROVINCE_LABEL,
            $regions[ReportStatisticsService::UNKNOWN_PROVINCE_KEY]['province']
        );

        $this->actingAs($admin);
        Livewire::test(RegionalStatisticsWidget::class)
            ->assertSee(ReportStatisticsService::UNKNOWN_PROVINCE_LABEL)
            ->assertSee('Provinsi belum diketahui');

        CarbonImmutable::setTestNow();
    }

    public function test_category_and_period_filters_are_consistent_between_backend_charts_and_widget(): void
    {
        $tz = config('app.timezone');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', $tz));

        $admin = $this->makeUser('admin');
        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $jateng = HeritageSiteFactory::new()->create(['province' => 'Jawa Tengah']);

        // Dalam 30 hari terakhir
        DamageReportFactory::new()->count(3)->atSite($jabar)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(now()->subDays(3))->create();

        DamageReportFactory::new()->count(1)->atSite($jateng)->state([
            'category' => DamageCategory::Waste,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(now()->subDays(2))->create();

        // Di luar 30 hari terakhir (45 hari lalu)
        DamageReportFactory::new()->count(2)->atSite($jabar)->state([
            'category' => DamageCategory::Vandalism,
            'status' => ReportStatus::Verified->value,
        ])->submittedAt(now()->subDays(45))->create();

        $filters = [
            'period' => ReportStatisticsService::PERIOD_30_DAYS,
            'category' => DamageCategory::Vandalism->value,
        ];

        $regionalResp = $this->actingAs($admin)
            ->getJson('/admin/regional-statistics/data?'.http_build_query($filters))
            ->assertOk();

        $chartsResp = $this->actingAs($admin)
            ->getJson('/admin/report-charts/data?'.http_build_query($filters))
            ->assertOk();

        // Total laporan harus identik antara PBI #40 (charts) dan PBI #42 (regional)
        $this->assertSame(
            $chartsResp->json('summary.total_reports'),
            $regionalResp->json('summary.total_reports')
        );
        $this->assertSame(3, $regionalResp->json('summary.total_reports'));

        $regions = collect($regionalResp->json('regions'))->keyBy('region_key');
        $this->assertSame(3, $regions['Jawa Barat']['total_reports']);
        $this->assertSame(0, $regions['Jawa Tengah']['total_reports']);

        $this->actingAs($admin);
        Livewire::test(RegionalStatisticsWidget::class, ['pageFilters' => $filters])
            ->assertSee('Jawa Barat')
            ->assertSee('Jawa Tengah')
            ->assertSee('Belum ada laporan');

        CarbonImmutable::setTestNow();
    }

    public function test_agency_is_restricted_to_jurisdiction_provinces_including_direct_requests(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $agency = $this->makeUser('instansi', true, ['Jawa Barat', 'DKI Jakarta']);

        $jabar = HeritageSiteFactory::new()->create(['province' => 'Jawa Barat']);
        $bali = HeritageSiteFactory::new()->create(['province' => 'Bali']);
        $unknown = HeritageSiteFactory::new()->create(['province' => null]);

        DamageReportFactory::new()->count(2)->atSite($jabar)->submittedAt(now()->subDay())->create();
        DamageReportFactory::new()->count(4)->atSite($bali)->submittedAt(now()->subDay())->create();
        DamageReportFactory::new()->count(3)->atSite($unknown)->submittedAt(now()->subDay())->create();

        // Agency melihat Jawa Barat (2 laporan) dan DKI Jakarta (0 laporan, tetap yurisdiksinya), tidak pernah Bali / Unknown
        $resp = $this->actingAs($agency)
            ->getJson('/admin/regional-statistics/data')
            ->assertOk();

        $resp->assertJsonPath('summary.total_reports', 2);
        $resp->assertJsonPath('summary.total_regions', 2);
        $resp->assertJsonPath('summary.regions_with_reports', 1);
        $resp->assertJsonPath('summary.regions_without_reports', 1);
        $resp->assertJsonPath('summary.unknown_province_reports', 0);

        $keys = collect($resp->json('regions'))->pluck('region_key')->all();
        $this->assertEqualsCanonicalizing(['Jawa Barat', 'DKI Jakarta'], $keys);
        $this->assertNotContains('Bali', $keys);
        $this->assertNotContains(ReportStatisticsService::UNKNOWN_PROVINCE_KEY, $keys);

        // Request langsung provinsi luar yurisdiksi atau unknown ditolak 403
        $this->actingAs($agency)
            ->getJson('/admin/regional-statistics/data?province=Bali')
            ->assertForbidden();

        // Validasi yurisdiksi memakai nilai provinsi yang sama dengan normalisasi filter.
        $this->actingAs($agency)
            ->getJson('/admin/regional-statistics/data?province='.rawurlencode('  Jawa Barat  '))
            ->assertOk()
            ->assertJsonPath('summary.total_reports', 2)
            ->assertJsonPath('regions.0.region_key', 'Jawa Barat');

        $this->actingAs($agency)
            ->getJson('/admin/regional-statistics/data?province='.ReportStatisticsService::UNKNOWN_PROVINCE_KEY)
            ->assertForbidden();

        // Livewire widget dengan pageFilters provinsi luar yurisdiksi tidak menampilkan Bali
        $this->actingAs($agency);
        Livewire::test(RegionalStatisticsWidget::class, ['pageFilters' => ['province' => 'Bali']])
            ->assertDontSee('Bali')
            ->assertSee('Tidak ada data statistik wilayah untuk ditampilkan');

        // Dashboard /admin merender widget untuk Agency tanpa Bali
        $this->actingAs($agency)
            ->get('/admin/statistik')
            ->assertOk()
            ->assertSee('Ringkasan Statistik per Wilayah (Yurisdiksi Anda)')
            ->assertSee('Jawa Barat')
            ->assertSee('DKI Jakarta')
            ->assertDontSee('Bali');

        CarbonImmutable::setTestNow();
    }

    public function test_empty_state_when_no_regions_or_no_reports_exist(): void
    {
        $admin = $this->makeUser('admin');
        $agencyNoProvince = $this->makeUser('instansi', true, []);

        // DB kosong untuk Admin
        $this->actingAs($admin)
            ->getJson('/admin/regional-statistics/data')
            ->assertOk()
            ->assertJsonPath('regions', [])
            ->assertJsonPath('summary.total_regions', 0)
            ->assertJsonPath('summary.total_reports', 0);

        $this->actingAs($admin);
        Livewire::test(RegionalStatisticsWidget::class)
            ->assertSee('Tidak ada data statistik wilayah untuk ditampilkan')
            ->assertSee('Belum ada data wilayah maupun laporan');

        // Agency tanpa penugasan provinsi
        $this->actingAs($agencyNoProvince)
            ->getJson('/admin/regional-statistics/data')
            ->assertOk()
            ->assertJsonPath('regions', [])
            ->assertJsonPath('summary.total_regions', 0);

        $this->actingAs($agencyNoProvince);
        Livewire::test(RegionalStatisticsWidget::class)
            ->assertSee('Tidak ada data statistik wilayah untuk ditampilkan')
            ->assertSee('belum memiliki penugasan provinsi');

        // Wilayah ada tapi seluruhnya 0 laporan pada filter aktif
        HeritageSiteFactory::new()->create(['province' => 'Lampung']);
        $this->actingAs($admin);
        Livewire::test(RegionalStatisticsWidget::class)
            ->assertSee('Lampung')
            ->assertSee('Belum ada laporan')
            ->assertSee('Seluruh wilayah pada cakupan dan filter aktif memiliki 0 laporan.');
    }

    public function test_unauthorized_and_inactive_users_cannot_access_regional_statistics_endpoint(): void
    {
        $warga = $this->makeUser('warga');
        $moderator = $this->makeUser('moderator');
        $inactiveAdmin = $this->makeUser('admin', false);

        $this->getJson('/admin/regional-statistics/data')->assertUnauthorized();

        foreach ([$warga, $moderator, $inactiveAdmin] as $user) {
            $this->actingAs($user)
                ->getJson('/admin/regional-statistics/data')
                ->assertForbidden();
        }
    }

    public function test_regional_statistics_payload_never_exposes_reporter_pii(): void
    {
        $reporter = User::factory()->create([
            'name' => 'Pelapor Sensitif',
            'email' => 'sensitif@warisalam.test',
        ]);
        $admin = $this->makeUser('admin');
        $site = HeritageSiteFactory::new()->create(['province' => 'Jambi']);

        DamageReportFactory::new()->atSite($site)->state([
            'user_id' => $reporter->id,
            'is_anonymous' => true,
            'status' => ReportStatus::Pending->value,
        ])->submittedAt(now())->create();

        $resp = $this->actingAs($admin)
            ->getJson('/admin/regional-statistics/data')
            ->assertOk();

        $json = json_encode($resp->json());
        $this->assertStringNotContainsString('Pelapor Sensitif', $json);
        $this->assertStringNotContainsString('sensitif@warisalam.test', $json);
        $this->assertStringNotContainsString('"user_id"', $json);
    }
}
