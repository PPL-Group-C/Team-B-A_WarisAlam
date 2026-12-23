<?php

namespace Tests\Feature;

use App\Enums\SiteStatus;
use App\Filament\Widgets\TopThreatenedSitesWidget;
use App\Models\User;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TopThreatenedSitesTest extends TestCase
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

    public function test_sites_are_sorted_by_threat_score_descending_with_project_status_thresholds(): void
    {
        $admin = $this->makeUser('admin');

        $safe = HeritageSiteFactory::new()->create([
            'name' => 'Candi Borobudur',
            'province' => 'Jawa Tengah',
            'threat_score' => 4.99,
            'status' => SiteStatus::fromScore(4.99)->value,
        ]);

        $watch = HeritageSiteFactory::new()->create([
            'name' => 'Kota Tua Jakarta',
            'province' => 'DKI Jakarta',
            'threat_score' => 5.00,
            'status' => SiteStatus::fromScore(5.00)->value,
        ]);

        $threatened = HeritageSiteFactory::new()->create([
            'name' => 'Muaro Jambi',
            'province' => 'Jambi',
            'threat_score' => 15.00,
            'status' => SiteStatus::fromScore(15.00)->value,
        ]);

        $highest = HeritageSiteFactory::new()->create([
            'name' => 'Taman Nasional Gunung Leuser',
            'province' => 'Aceh',
            'threat_score' => 21.40,
            'status' => SiteStatus::fromScore(21.40)->value,
        ]);

        $resp = $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk();

        $resp->assertJsonPath('meta.total_scored', 4);
        $resp->assertJsonPath('items.0.id', $highest->id);
        $resp->assertJsonPath('items.0.status', SiteStatus::Threatened->value);
        $resp->assertJsonPath('items.0.status_label', SiteStatus::Threatened->label());
        $resp->assertJsonPath('items.1.id', $threatened->id);
        $resp->assertJsonPath('items.1.status', SiteStatus::Threatened->value);
        $resp->assertJsonPath('items.2.id', $watch->id);
        $resp->assertJsonPath('items.2.status', SiteStatus::Watch->value);
        $resp->assertJsonPath('items.2.status_label', SiteStatus::Watch->label());
        $resp->assertJsonPath('items.3.id', $safe->id);
        $resp->assertJsonPath('items.3.status', SiteStatus::Safe->value);
        $resp->assertJsonPath('items.3.status_label', SiteStatus::Safe->label());

        $this->actingAs($admin);

        Livewire::test(TopThreatenedSitesWidget::class)
            ->assertCanSeeTableRecords([$highest, $threatened, $watch, $safe], inOrder: true)
            ->assertSee('Terancam')
            ->assertSee('Waspada')
            ->assertSee('Aman');
    }

    public function test_equal_scores_produce_deterministic_and_repeatable_ordering(): void
    {
        $admin = $this->makeUser('admin');

        $siteZ = HeritageSiteFactory::new()->create([
            'name' => 'Situs Zebra',
            'province' => 'Bali',
            'threat_score' => 15.00,
            'status' => SiteStatus::Threatened->value,
        ]);

        $siteA = HeritageSiteFactory::new()->create([
            'name' => 'Situs Alpha',
            'province' => 'Jawa Barat',
            'threat_score' => 15.00,
            'status' => SiteStatus::Threatened->value,
        ]);

        $siteM = HeritageSiteFactory::new()->create([
            'name' => 'Situs Merapi',
            'province' => 'DI Yogyakarta',
            'threat_score' => 15.00,
            'status' => SiteStatus::Threatened->value,
        ]);

        $firstIds = $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk()
            ->json('items.*.id');

        $secondIds = $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk()
            ->json('items.*.id');

        $this->assertSame([$siteA->id, $siteM->id, $siteZ->id], $firstIds);
        $this->assertSame($firstIds, $secondIds);

        $this->actingAs($admin);
        Livewire::test(TopThreatenedSitesWidget::class)
            ->assertCanSeeTableRecords([$siteA, $siteM, $siteZ], inOrder: true);
    }

    public function test_unscored_sites_are_not_shown_as_high_threat_and_empty_state_is_explained(): void
    {
        $admin = $this->makeUser('admin');

        // Situs tanpa skor (default threat_score = 0, score_updated_at = null)
        $unscored = HeritageSiteFactory::new()->create([
            'name' => 'Situs Belum Dinilai',
            'province' => 'Jawa Tengah',
        ]);

        // Ketika hanya ada situs tanpa skor, daftar kosong dan penyebabnya dijelaskan
        $emptyResp = $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk();

        $emptyResp->assertJsonPath('items', []);
        $emptyResp->assertJsonPath('meta.total_scored', 0);
        $emptyResp->assertJsonPath('meta.unscored_excluded', 1);
        $this->assertStringContainsString('1 situs belum memiliki skor ancaman', (string) $emptyResp->json('empty_message'));

        $this->actingAs($admin);
        Livewire::test(TopThreatenedSitesWidget::class)
            ->assertSee('Belum ada situs dengan threat score untuk ditampilkan')
            ->assertSee('1 situs belum memiliki skor ancaman');

        // Jika ada situs dengan skor aktif dan situs terskor 0 secara eksplisit, situs tanpa skor tetap dikecualikan
        $explicitZero = HeritageSiteFactory::new()->create([
            'name' => 'Situs Aman Terskor',
            'province' => 'Bali',
            'threat_score' => 0.00,
            'status' => SiteStatus::Safe->value,
            'score_updated_at' => now(),
        ]);

        $threatened = HeritageSiteFactory::new()->create([
            'name' => 'Situs Rawan',
            'province' => 'Jambi',
            'threat_score' => 16.50,
            'status' => SiteStatus::Threatened->value,
            'score_updated_at' => now(),
        ]);

        $resp = $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk();

        $resp->assertJsonPath('meta.total_scored', 2);
        $resp->assertJsonPath('meta.unscored_excluded', 1);
        $this->assertSame([$threatened->id, $explicitZero->id], $resp->json('items.*.id'));
        $this->assertNotContains($unscored->id, $resp->json('items.*.id'));

        Livewire::test(TopThreatenedSitesWidget::class)
            ->assertCanSeeTableRecords([$threatened, $explicitZero], inOrder: true)
            ->assertCanNotSeeTableRecords([$unscored]);
    }

    public function test_empty_state_when_no_sites_exist_in_database(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk()
            ->assertJsonPath('items', [])
            ->assertJsonPath('meta.total_scored', 0);

        $this->actingAs($admin);
        Livewire::test(TopThreatenedSitesWidget::class)
            ->assertSee('Belum ada situs dengan threat score untuk ditampilkan');
    }

    public function test_admin_sees_all_provinces_while_agency_is_restricted_to_jurisdiction(): void
    {
        $admin = $this->makeUser('admin');
        $superAdmin = $this->makeUser('superadmin');
        $agency = $this->makeUser('instansi', true, ['Jawa Barat']);
        $agencyNoProvince = $this->makeUser('instansi', true, []);

        $jabarSite = HeritageSiteFactory::new()->create([
            'name' => 'Situs Jawa Barat',
            'province' => 'Jawa Barat',
            'threat_score' => 12.00,
            'status' => SiteStatus::Watch->value,
        ]);

        $baliSite = HeritageSiteFactory::new()->create([
            'name' => 'Situs Bali',
            'province' => 'Bali',
            'threat_score' => 25.00,
            'status' => SiteStatus::Threatened->value,
        ]);

        $unknownSite = HeritageSiteFactory::new()->create([
            'name' => 'Situs Tanpa Provinsi',
            'province' => null,
            'threat_score' => 9.00,
            'status' => SiteStatus::Watch->value,
        ]);

        // Admin dan Superadmin melihat lintas wilayah termasuk provinsi tidak diketahui
        foreach ([$admin, $superAdmin] as $globalUser) {
            $resp = $this->actingAs($globalUser)
                ->getJson('/admin/top-threatened-sites/data')
                ->assertOk();

            $this->assertSame([$baliSite->id, $jabarSite->id, $unknownSite->id], $resp->json('items.*.id'));
        }

        // Agency hanya melihat situs di Jawa Barat
        $agencyResp = $this->actingAs($agency)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk();

        $this->assertSame([$jabarSite->id], $agencyResp->json('items.*.id'));
        $agencyResp->assertJsonPath('meta.total_scored', 1);

        // Request langsung ke provinsi di luar yurisdiksi Agency ditolak 403
        $this->actingAs($agency)
            ->getJson('/admin/top-threatened-sites/data?province=Bali')
            ->assertForbidden();

        // Agency di Dashboard & Livewire widget tidak melihat Situs Bali meski pageFilters diubah ke Bali
        $this->actingAs($agency)
            ->get('/admin/statistik')
            ->assertOk()
            ->assertSee('Situs Paling Terancam (Yurisdiksi Anda)')
            ->assertSee('Situs Jawa Barat')
            ->assertDontSee('Situs Bali');

        Livewire::test(TopThreatenedSitesWidget::class, ['pageFilters' => ['province' => 'Bali']])
            ->assertCanNotSeeTableRecords([$baliSite, $jabarSite]);

        // Agency tanpa penugasan provinsi mendapat daftar kosong informatif
        $this->actingAs($agencyNoProvince)
            ->getJson('/admin/top-threatened-sites/data')
            ->assertOk()
            ->assertJsonPath('items', [])
            ->assertJsonPath('meta.total_scored', 0);
    }

    public function test_unauthorized_and_inactive_users_cannot_access_top_threatened_sites_endpoint(): void
    {
        $warga = $this->makeUser('warga');
        $moderator = $this->makeUser('moderator');
        $inactiveAgency = $this->makeUser('instansi', false, ['Jawa Barat']);

        $this->getJson('/admin/top-threatened-sites/data')->assertUnauthorized();

        foreach ([$warga, $moderator, $inactiveAgency] as $user) {
            $this->actingAs($user)
                ->getJson('/admin/top-threatened-sites/data')
                ->assertForbidden();
        }
    }

    public function test_limit_parameter_and_status_filter_work_consistently(): void
    {
        $admin = $this->makeUser('admin');

        HeritageSiteFactory::new()->create([
            'name' => 'Situs Terancam 1',
            'province' => 'Jambi',
            'threat_score' => 20.00,
            'status' => SiteStatus::Threatened->value,
        ]);
        HeritageSiteFactory::new()->create([
            'name' => 'Situs Terancam 2',
            'province' => 'Aceh',
            'threat_score' => 18.00,
            'status' => SiteStatus::Threatened->value,
        ]);
        HeritageSiteFactory::new()->create([
            'name' => 'Situs Waspada',
            'province' => 'Bali',
            'threat_score' => 8.00,
            'status' => SiteStatus::Watch->value,
        ]);

        $resp = $this->actingAs($admin)
            ->getJson('/admin/top-threatened-sites/data?status=threatened&limit=1')
            ->assertOk();

        $resp->assertJsonPath('meta.total_scored', 2);
        $resp->assertJsonPath('meta.returned', 1);
        $resp->assertJsonPath('items.0.name', 'Situs Terancam 1');
    }
}
