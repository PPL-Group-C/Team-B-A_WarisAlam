<?php

namespace Tests\Feature\Moderation;

use App\Models\User;
use Database\Factories\DamageReportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** Sprint 1 review: fake reports and the role hierarchy. */
class OwnReportTest extends TestCase
{
    use CreatesRoleUsers, RefreshDatabase;

    public function test_staff_cannot_decide_on_their_own_report(): void
    {
        foreach (['moderator', 'admin', 'superadmin'] as $role) {
            $user = $this->userWithRole($role);
            $report = DamageReportFactory::new()->create(['user_id' => $user->id]);
            $parent = DamageReportFactory::new()->create(['heritage_site_id' => $report->heritage_site_id]);

            $this->actingAs($user)->post(route('moderation.approve', $report))->assertSessionHas('error');
            $this->post(route('moderation.reject', $report), ['rejection_reason' => 'Laporan ini tidak benar.'])->assertSessionHas('error');
            $this->post(route('moderation.duplicate', $report), ['duplicate_of_id' => $parent->id])->assertSessionHas('error');

            $this->assertSame('pending', $report->fresh()->status, $role);
        }
    }

    public function test_the_21st_report_within_an_hour_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (range(1, 20) as $i) {
            $this->post(route('reports.store'))->assertRedirect();
        }

        $this->post(route('reports.store'))->assertTooManyRequests();
    }
}
