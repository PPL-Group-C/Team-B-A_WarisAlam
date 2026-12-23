<?php

namespace Tests\Feature;

use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteCheckIn;
use App\Models\User;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** PBI-38 (Raihan): check-in GPS, sah hanya di dalam radius situs. */
class SiteCheckInTest extends TestCase
{
    use RefreshDatabase;

    private const SITE_LAT = -7.607874;

    private const SITE_LNG = 110.203751;

    /** Meter per derajat lintang (radius bumi 6.371 km). */
    private const METERS_PER_DEGREE = 111_194.9266;

    protected function setUp(): void
    {
        parent::setUp();

        config(['adoption.checkin.radius_m' => 500]);
    }

    private function site(array $attributes = []): HeritageSite
    {
        return HeritageSiteFactory::new()->create([
            'name' => 'Candi Uji Check-in',
            'latitude' => self::SITE_LAT,
            'longitude' => self::SITE_LNG,
            ...$attributes,
        ]);
    }

    private function adopter(HeritageSite $site): User
    {
        $user = User::factory()->create();
        SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $user->id]);

        return $user;
    }

    /** Posisi sekian meter di utara titik situs. */
    private function north(float $meters, int $accuracy = 12): array
    {
        return [
            'latitude' => self::SITE_LAT + $meters / self::METERS_PER_DEGREE,
            'longitude' => self::SITE_LNG,
            'accuracy' => $accuracy,
        ];
    }

    // ---- Dalam radius -------------------------------------------------------------

    public function test_check_in_inside_the_radius_is_recorded(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);

        $this->actingAs($user)
            ->post(route('sites.check-in', $site), $this->north(120, 8))
            ->assertRedirect(route('sites.show', $site).'#adopsi')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('adoption_status', 'Check-in berhasil! Kamu berada 120 m dari titik situs.');

        $checkIn = SiteCheckIn::sole();
        $this->assertSame($user->id, $checkIn->user_id);
        $this->assertSame($site->id, $checkIn->heritage_site_id);
        $this->assertSame(120, $checkIn->distance_m);
        $this->assertSame(8, $checkIn->accuracy_m);
    }

    public function test_check_in_at_the_site_point_is_recorded(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->post(route('sites.check-in', $site), ['latitude' => self::SITE_LAT, 'longitude' => self::SITE_LNG])
            ->assertSessionHas('adoption_status', 'Check-in berhasil! Kamu berada 0 m dari titik situs.');

        $this->assertNull(SiteCheckIn::sole()->accuracy_m);
    }

    public function test_check_in_just_inside_the_radius_is_valid(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->post(route('sites.check-in', $site), $this->north(499))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('site_checkins', 1);
    }

    // ---- Di luar radius -----------------------------------------------------------

    public function test_check_in_just_outside_the_radius_is_rejected(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->post(route('sites.check-in', $site), $this->north(501))
            ->assertSessionHasErrorsIn('adoption', [
                'location' => 'Check-in gagal: kamu berada 501 m dari titik situs. Check-in hanya sah dalam radius 500 m.',
            ]);

        $this->assertDatabaseCount('site_checkins', 0);
    }

    public function test_check_in_far_from_the_site_is_rejected(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->from(route('sites.show', $site))
            ->post(route('sites.check-in', $site), $this->north(3250))
            ->assertRedirect(route('sites.show', $site).'#adopsi')
            ->assertSessionHasErrorsIn('adoption', [
                'location' => 'Check-in gagal: kamu berada 3,3 km dari titik situs. Check-in hanya sah dalam radius 500 m.',
            ]);

        $this->assertDatabaseCount('site_checkins', 0);
    }

    public function test_rejection_message_is_shown_on_the_site_page(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->followingRedirects()
            ->post(route('sites.check-in', $site), $this->north(3250))
            ->assertOk()
            ->assertSee('Check-in gagal: kamu berada 3,3 km dari titik situs. Check-in hanya sah dalam radius 500 m.');
    }

    public function test_site_radius_overrides_the_default_radius(): void
    {
        $park = $this->site(['name' => 'Taman Nasional Uji', 'checkin_radius_m' => 5000]);

        $this->actingAs($this->adopter($park))
            ->post(route('sites.check-in', $park), $this->north(3250))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('site_checkins', 1);
        $this->get(route('sites.show', $park))->assertSee('5,0 km');
    }

    // ---- Aturan lain ---------------------------------------------------------------

    public function test_only_adopters_can_check_in(): void
    {
        $site = $this->site();

        $this->actingAs(User::factory()->create())
            ->post(route('sites.check-in', $site), $this->north(10))
            ->assertSessionHasErrorsIn('adoption', ['site' => 'Adopsi situs ini terlebih dahulu untuk bisa check-in.']);

        $this->assertDatabaseCount('site_checkins', 0);
    }

    public function test_adopting_another_site_does_not_allow_check_in_here(): void
    {
        $site = $this->site();
        $user = $this->adopter($this->site(['name' => 'Situs Lain']));

        $this->actingAs($user)
            ->post(route('sites.check-in', $site), $this->north(10))
            ->assertSessionHasErrorsIn('adoption', ['site']);
    }

    public function test_guest_cannot_check_in(): void
    {
        $site = $this->site();

        $this->post(route('sites.check-in', $site), $this->north(10))
            ->assertRedirect(route('filament.admin.auth.login'));

        $this->assertDatabaseCount('site_checkins', 0);
    }

    public function test_only_one_check_in_per_site_per_day(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);
        $this->actingAs($user)->post(route('sites.check-in', $site), $this->north(10));

        $this->post(route('sites.check-in', $site), $this->north(20))
            ->assertSessionHasErrorsIn('adoption', ['location' => 'Kamu sudah check-in di situs ini hari ini. Coba lagi besok.']);

        $this->assertDatabaseCount('site_checkins', 1);
    }

    public function test_a_new_day_starts_at_midnight_western_indonesia_time(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);

        Carbon::setTestNow(Carbon::parse('2026-12-10 23:30', 'Asia/Jakarta'));
        $this->actingAs($user)->post(route('sites.check-in', $site), $this->north(10))->assertSessionHasNoErrors();

        Carbon::setTestNow(Carbon::parse('2026-12-11 00:30', 'Asia/Jakarta'));
        $this->post(route('sites.check-in', $site), $this->north(10))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('site_checkins', 2);
        Carbon::setTestNow();
    }

    public function test_checking_in_at_one_site_does_not_block_another_site(): void
    {
        $first = $this->site();
        $second = $this->site(['name' => 'Situs Kedua']);
        $user = $this->adopter($first);
        SiteAdoption::create(['heritage_site_id' => $second->id, 'user_id' => $user->id]);

        $this->actingAs($user)->post(route('sites.check-in', $first), $this->north(10))->assertSessionHasNoErrors();
        $this->post(route('sites.check-in', $second), $this->north(10))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('site_checkins', 2);
    }

    // ---- Validasi koordinat -------------------------------------------------------------

    public function test_coordinates_are_required(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->post(route('sites.check-in', $site), [])
            ->assertSessionHasErrorsIn('adoption', [
                'latitude' => 'Lokasi GPS belum terbaca. Izinkan akses lokasi lalu coba lagi.',
                'longitude',
            ]);

        $this->assertDatabaseCount('site_checkins', 0);
    }

    public function test_coordinates_must_be_on_earth(): void
    {
        $site = $this->site();

        $this->actingAs($this->adopter($site))
            ->post(route('sites.check-in', $site), ['latitude' => 91, 'longitude' => 181, 'accuracy' => -1])
            ->assertSessionHasErrorsIn('adoption', ['latitude', 'longitude', 'accuracy']);

        $this->assertDatabaseCount('site_checkins', 0);
    }

    // ---- Tampilan di detail situs ------------------------------------------------------

    public function test_site_page_shows_radius_and_my_check_ins(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);

        $this->actingAs($user)
            ->get(route('sites.show', $site))
            ->assertSee('Check-in hanya sah dalam radius')
            ->assertSee('500 m')
            ->assertSeeInOrder(['data-testid="my-checkins"', '0'], false)
            ->assertSee('Belum pernah');

        $this->post(route('sites.check-in', $site), $this->north(10));

        $this->get(route('sites.show', $site))
            ->assertSeeInOrder(['data-testid="my-checkins"', '1'], false)
            ->assertSee('Sudah Check-in Hari Ini');
    }
}
