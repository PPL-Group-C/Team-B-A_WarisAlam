<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use App\Models\User;
use App\Services\SiteGuardianService;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI-39 (Raihan): badge Site Guardian setelah cukup check-in atau laporan terverifikasi. */
class SiteGuardianBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'adoption.checkin.radius_m' => 500,
            'adoption.guardian.min_checkins' => 5,
            'adoption.guardian.min_verified_reports' => 3,
        ]);
    }

    private function site(array $attributes = []): HeritageSite
    {
        return HeritageSiteFactory::new()->create([
            'name' => 'Candi Uji Guardian',
            'latitude' => -7.607874,
            'longitude' => 110.203751,
            ...$attributes,
        ]);
    }

    private function adopter(HeritageSite $site, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $user->id]);

        return $user;
    }

    /** Check-in lewat HTTP, satu hari sekali, mulai $days hari yang lalu. */
    private function checkInOnDays(User $user, HeritageSite $site, int $days): void
    {
        $today = now()->startOfDay()->addHours(3); // 10.00 WIB

        foreach (range($days - 1, 0) as $daysAgo) {
            $this->travelTo($today->copy()->subDays($daysAgo));
            $this->actingAs($user)
                ->post(route('sites.check-in', $site), ['latitude' => $site->latitude, 'longitude' => $site->longitude])
                ->assertSessionHasNoErrors();
        }
        $this->travelBack();
    }

    private function report(User $user, HeritageSite $site, ReportStatus $status = ReportStatus::Pending, array $attributes = []): DamageReport
    {
        return DamageReportFactory::new()->atSite($site)->create([
            'user_id' => $user->id,
            'status' => $status->value,
            ...$attributes,
        ]);
    }

    // ---- Lewat check-in ---------------------------------------------------------------

    public function test_four_check_ins_are_not_enough(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);

        $this->checkInOnDays($user, $site, 4);

        $this->assertDatabaseCount('site_badges', 0);
        $this->actingAs($user)->get(route('sites.show', $site))
            ->assertSee('Menuju badge Site Guardian')
            ->assertSeeInOrder(['Check-in', '4/5'])
            ->assertSee('Belum ada Site Guardian di situs ini.');
    }

    public function test_fifth_check_in_awards_the_site_guardian_badge(): void
    {
        $site = $this->site();
        $user = $this->adopter($site, ['name' => 'Rani Penjaga']);
        $this->checkInOnDays($user, $site, 4);
        $this->travelTo(now()->addDay()); // kunjungan kelima, besok

        $this->actingAs($user)
            ->post(route('sites.check-in', $site), ['latitude' => $site->latitude, 'longitude' => $site->longitude])
            ->assertSessionHas('badge_awarded', 'Selamat! Kamu meraih badge Site Guardian untuk Candi Uji Guardian.');

        $badge = SiteBadge::sole();
        $this->assertSame($user->id, $badge->user_id);
        $this->assertSame($site->id, $badge->heritage_site_id);
        $this->assertSame(SiteBadge::GUARDIAN, $badge->type);
        $this->assertSame(SiteBadge::REASON_CHECKINS, $badge->reason);

        $this->get(route('sites.show', $site))
            ->assertSee('Kamu adalah Site Guardian situs ini')
            ->assertSeeInOrder(['Site Guardian', 'Rani Penjaga', '5 kali check-in']);
    }

    public function test_badge_is_awarded_only_once(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);

        $this->checkInOnDays($user, $site, 7);

        $this->assertSame(1, SiteBadge::count());
    }

    public function test_check_ins_at_different_sites_are_not_combined(): void
    {
        $first = $this->site();
        $second = $this->site(['name' => 'Situs Kedua']);
        $user = $this->adopter($first);
        SiteAdoption::create(['heritage_site_id' => $second->id, 'user_id' => $user->id]);

        $this->checkInOnDays($user, $first, 3);
        $this->checkInOnDays($user, $second, 2);

        $this->assertDatabaseCount('site_badges', 0);
    }

    // ---- Lewat laporan terverifikasi -------------------------------------------------

    public function test_third_verified_report_awards_the_badge(): void
    {
        $site = $this->site();
        $user = User::factory()->create();
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Resolved);
        $pending = $this->report($user, $site);

        $this->assertDatabaseCount('site_badges', 0);

        $pending->update(['status' => ReportStatus::Verified->value]); // moderator menyetujui

        $badge = SiteBadge::sole();
        $this->assertSame($user->id, $badge->user_id);
        $this->assertSame(SiteBadge::REASON_REPORTS, $badge->reason);
    }

    public function test_pending_and_rejected_reports_do_not_count(): void
    {
        $site = $this->site();
        $user = User::factory()->create();
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Pending);
        $this->report($user, $site, ReportStatus::Rejected);

        $this->assertDatabaseCount('site_badges', 0);
        $this->assertSame(2, app(SiteGuardianService::class)->verifiedReportCount($user, $site));
    }

    public function test_duplicate_reports_do_not_count(): void
    {
        $site = $this->site();
        $user = User::factory()->create();
        $parent = $this->report(User::factory()->create(), $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified, ['duplicate_of_id' => $parent->id]);

        $this->assertFalse(SiteBadge::where('user_id', $user->id)->exists());
    }

    public function test_anonymous_reports_do_not_count(): void
    {
        $site = $this->site();
        $user = User::factory()->create();
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified, ['is_anonymous' => true]);

        $this->assertDatabaseCount('site_badges', 0);
    }

    public function test_reports_at_other_sites_do_not_count(): void
    {
        $site = $this->site();
        $other = $this->site(['name' => 'Situs Lain']);
        $user = User::factory()->create();
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $site, ReportStatus::Verified);
        $this->report($user, $other, ReportStatus::Verified);

        $this->assertDatabaseCount('site_badges', 0);
    }

    // ---- Tampilan & lainnya ------------------------------------------------------------

    public function test_badge_stays_after_unadopting(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);
        $this->checkInOnDays($user, $site, 5);

        $this->actingAs($user)->delete(route('sites.unadopt', $site));

        $this->assertDatabaseCount('site_badges', 1);
        $this->get(route('adoptions.index'))
            ->assertSee('Site Guardian &middot; Candi Uji Guardian', false)
            ->assertSeeInOrder(['data-testid="badge-count"', '1'], false);
    }

    public function test_my_adoptions_page_shows_earned_badge(): void
    {
        $site = $this->site();
        $user = $this->adopter($site);
        $this->checkInOnDays($user, $site, 5);

        $this->actingAs($user)
            ->get(route('adoptions.index'))
            ->assertSee('Diraih')
            ->assertSee('5 kali check-in')
            ->assertSeeInOrder(['data-testid="badge-count"', '1'], false);
    }

    public function test_guests_see_the_guardian_list_but_no_progress(): void
    {
        $site = $this->site();
        $guardian = User::factory()->create(['name' => 'Bima Penjaga']);
        SiteBadge::create([
            'heritage_site_id' => $site->id, 'user_id' => $guardian->id,
            'type' => SiteBadge::GUARDIAN, 'reason' => SiteBadge::REASON_REPORTS, 'awarded_at' => now(),
        ]);

        $this->get(route('sites.show', $site))
            ->assertSee('Bima Penjaga')
            ->assertSee('3 laporan terverifikasi')
            ->assertDontSee('Menuju badge Site Guardian');
    }

    public function test_sync_command_awards_badges_for_existing_data(): void
    {
        $site = $this->site();
        $visitor = User::factory()->create();
        $reporter = User::factory()->create();
        $beginner = User::factory()->create();

        foreach (range(1, 5) as $day) {
            SiteCheckIn::create([
                'heritage_site_id' => $site->id, 'user_id' => $visitor->id,
                'latitude' => $site->latitude, 'longitude' => $site->longitude, 'distance_m' => 0,
                'created_at' => now()->subDays($day),
            ]);
        }
        SiteCheckIn::create([
            'heritage_site_id' => $site->id, 'user_id' => $beginner->id,
            'latitude' => $site->latitude, 'longitude' => $site->longitude, 'distance_m' => 0,
        ]);
        DamageReport::withoutEvents(function () use ($reporter, $site) {
            foreach (range(1, 3) as $i) {
                $this->report($reporter, $site, ReportStatus::Verified);
            }
        });
        $this->assertDatabaseCount('site_badges', 0);

        $this->artisan('sites:sync-guardian-badges')
            ->expectsOutput('Awarded 2 new Site Guardian badges.')
            ->assertSuccessful();

        $this->assertEqualsCanonicalizing([$visitor->id, $reporter->id], SiteBadge::pluck('user_id')->all());

        $this->artisan('sites:sync-guardian-badges')->expectsOutput('Awarded 0 new Site Guardian badges.');
    }
}
