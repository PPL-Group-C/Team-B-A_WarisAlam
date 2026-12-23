<?php

namespace Tests\Feature;

use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use App\Models\User;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI-37 (Raihan): warga mengadopsi dan berhenti mengadopsi situs. */
class SiteAdoptionTest extends TestCase
{
    use RefreshDatabase;

    private function site(array $attributes = []): HeritageSite
    {
        return HeritageSiteFactory::new()->create([
            'name' => 'Candi Uji Adopsi',
            'province' => 'Jawa Tengah',
            'city' => 'Kabupaten Magelang',
            'status' => 'safe',
            'threat_score' => 1.4,
            ...$attributes,
        ]);
    }

    private function adopt(User $user, HeritageSite $site): SiteAdoption
    {
        return SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $user->id]);
    }

    // ---- Tamu ---------------------------------------------------------------

    public function test_guest_is_invited_to_sign_in_before_adopting(): void
    {
        $this->get(route('sites.show', $this->site()))
            ->assertOk()
            ->assertSee('Adopsi &amp; Check-in', false)
            ->assertSee('Masuk untuk Mengadopsi')
            ->assertDontSee('Adopsi Situs Ini');
    }

    public function test_guest_cannot_adopt_and_is_sent_to_sign_in(): void
    {
        $site = $this->site();

        $this->from(route('sites.show', $site))
            ->post(route('sites.adopt', $site))
            ->assertRedirect(route('filament.admin.auth.login'));

        $this->assertSame(route('sites.show', $site), session('url.intended'));
        $this->assertDatabaseCount('site_adoptions', 0);
    }

    public function test_guest_cannot_open_my_adoptions_page(): void
    {
        $this->get(route('adoptions.index'))->assertRedirect(route('filament.admin.auth.login'));
    }

    // ---- Adopsi -------------------------------------------------------------

    public function test_citizen_sees_adopt_button(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('sites.show', $this->site()))
            ->assertOk()
            ->assertSee('Adopsi Situs Ini')
            ->assertDontSee('Berhenti Adopsi');
    }

    public function test_citizen_can_adopt_a_site(): void
    {
        $user = User::factory()->create();
        $site = $this->site();

        $this->actingAs($user)
            ->post(route('sites.adopt', $site))
            ->assertRedirect(route('sites.show', $site).'#adopsi')
            ->assertSessionHas('adoption_status', 'Kamu sekarang mengadopsi Candi Uji Adopsi. Check-in saat berkunjung untuk mencatat kunjunganmu.');

        $this->assertDatabaseHas('site_adoptions', ['heritage_site_id' => $site->id, 'user_id' => $user->id]);

        $this->get(route('sites.show', $site))
            ->assertSee('Kamu mengadopsi situs ini')
            ->assertSee('Check-in di Lokasi')
            ->assertSee('Berhenti Adopsi')
            ->assertSeeInOrder(['data-testid="adopters-count"', '1'], false);
    }

    public function test_adopting_twice_keeps_a_single_adoption(): void
    {
        $user = User::factory()->create();
        $site = $this->site();
        $this->adopt($user, $site);

        $this->actingAs($user)
            ->post(route('sites.adopt', $site))
            ->assertSessionHas('adoption_status', 'Kamu sudah mengadopsi Candi Uji Adopsi.');

        $this->assertSame(1, SiteAdoption::where('heritage_site_id', $site->id)->count());
    }

    public function test_adopters_are_counted_per_site(): void
    {
        $site = $this->site();
        $other = $this->site(['name' => 'Situs Lain']);
        $this->adopt(User::factory()->create(), $site);
        $this->adopt(User::factory()->create(), $site);
        $this->adopt(User::factory()->create(), $other);

        $this->get(route('sites.show', $site))
            ->assertSeeInOrder(['data-testid="adopters-count"', '2'], false);
        $this->assertSame(2, $site->adopters()->count());
    }

    public function test_inactive_account_cannot_adopt(): void
    {
        $site = $this->site();

        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->post(route('sites.adopt', $site))
            ->assertForbidden();

        $this->assertDatabaseCount('site_adoptions', 0);
    }

    public function test_adopting_an_unknown_site_returns_404(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('sites.adopt', ['site' => 999]))
            ->assertNotFound();
    }

    // ---- Berhenti adopsi ------------------------------------------------------

    public function test_citizen_can_unadopt_from_the_site_page(): void
    {
        $user = User::factory()->create();
        $site = $this->site();
        $this->adopt($user, $site);

        $this->actingAs($user)
            ->delete(route('sites.unadopt', $site), ['redirect' => 'site'])
            ->assertRedirect(route('sites.show', $site).'#adopsi')
            ->assertSessionHas('adoption_status', 'Kamu berhenti mengadopsi Candi Uji Adopsi. Riwayat check-in dan badge-mu tetap tersimpan.');

        $this->assertDatabaseMissing('site_adoptions', ['heritage_site_id' => $site->id, 'user_id' => $user->id]);

        $this->get(route('sites.show', $site))->assertSee('Adopsi Situs Ini');
    }

    public function test_unadopt_from_my_adoptions_page_returns_there(): void
    {
        $user = User::factory()->create();
        $site = $this->site();
        $this->adopt($user, $site);

        $this->actingAs($user)
            ->from(route('adoptions.index'))
            ->delete(route('sites.unadopt', $site))
            ->assertRedirect(route('adoptions.index'));
    }

    public function test_unadopt_only_removes_my_own_adoption(): void
    {
        $user = User::factory()->create();
        $neighbour = User::factory()->create();
        $site = $this->site();
        $this->adopt($user, $site);
        $this->adopt($neighbour, $site);

        $this->actingAs($user)->delete(route('sites.unadopt', $site));

        $this->assertDatabaseHas('site_adoptions', ['heritage_site_id' => $site->id, 'user_id' => $neighbour->id]);
        $this->assertSame(1, $site->adopters()->count());
    }

    public function test_unadopt_without_adoption_changes_nothing(): void
    {
        $site = $this->site();

        $this->actingAs(User::factory()->create())
            ->delete(route('sites.unadopt', $site), ['redirect' => 'site'])
            ->assertSessionHas('adoption_status', 'Kamu belum mengadopsi Candi Uji Adopsi.');
    }

    public function test_unadopt_keeps_check_ins_and_badges(): void
    {
        $user = User::factory()->create();
        $site = $this->site();
        $this->adopt($user, $site);
        SiteCheckIn::create([
            'heritage_site_id' => $site->id, 'user_id' => $user->id,
            'latitude' => $site->latitude, 'longitude' => $site->longitude, 'distance_m' => 0,
        ]);
        SiteBadge::create([
            'heritage_site_id' => $site->id, 'user_id' => $user->id,
            'type' => SiteBadge::GUARDIAN, 'reason' => SiteBadge::REASON_CHECKINS, 'awarded_at' => now(),
        ]);

        $this->actingAs($user)->delete(route('sites.unadopt', $site));

        $this->assertDatabaseCount('site_checkins', 1);
        $this->assertDatabaseCount('site_badges', 1);
    }

    // ---- Halaman "Adopsi & Check-in Saya" --------------------------------------

    public function test_my_adoptions_page_lists_only_my_sites(): void
    {
        $user = User::factory()->create();
        $mine = $this->site(['name' => 'Candi Milikku']);
        $notMine = $this->site(['name' => 'Candi Orang Lain']);
        $this->adopt($user, $mine);
        $this->adopt(User::factory()->create(), $notMine);

        $this->actingAs($user)
            ->get(route('adoptions.index'))
            ->assertOk()
            ->assertSee('Adopsi &amp; Check-in Saya', false)
            ->assertSee('Candi Milikku')
            ->assertDontSee('Candi Orang Lain')
            ->assertSeeInOrder(['data-testid="adopted-count"', '1'], false);
    }

    public function test_my_adoptions_page_shows_check_in_totals(): void
    {
        $user = User::factory()->create();
        $site = $this->site();
        $this->adopt($user, $site);
        foreach (range(1, 2) as $day) {
            SiteCheckIn::create([
                'heritage_site_id' => $site->id, 'user_id' => $user->id,
                'latitude' => $site->latitude, 'longitude' => $site->longitude, 'distance_m' => 10,
                'created_at' => now()->subDays($day),
            ]);
        }

        $this->actingAs($user)
            ->get(route('adoptions.index'))
            ->assertSeeInOrder(['data-testid="checkin-total"', '2'], false)
            ->assertSee('2/5 check-in');
    }

    public function test_my_adoptions_page_has_an_empty_state(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('adoptions.index'))
            ->assertOk()
            ->assertSee('Kamu belum mengadopsi situs.')
            ->assertSee('Belum ada badge.');
    }

    public function test_navigation_links_to_my_adoptions_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('sites.show', $this->site()))
            ->assertSee('href="'.route('adoptions.index').'"', false);
    }
}
