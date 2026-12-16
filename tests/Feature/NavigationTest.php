<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    public function test_guest_can_go_from_the_welcome_page_to_the_map_and_login(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('href="'.route('map.index').'"', false)
            ->assertSee('href="'.route('filament.admin.auth.login').'"', false)
            ->assertDontSee('href="'.route('moderation.index').'"', false);

        $this->get('/map')->assertOk()
            ->assertSee('href="'.url('/').'"', false)
            ->assertSee('href="'.route('reports.create').'"', false);
    }

    public function test_guest_returns_to_the_report_form_after_login(): void
    {
        $this->get('/laporan/baru')->assertRedirect(route('filament.admin.auth.login'));

        $citizen = User::factory()->create();

        Livewire::test(Login::class)
            ->fillForm(['email' => $citizen->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect(route('reports.create'));
    }

    public function test_menu_shows_staff_pages_only_to_the_right_role(): void
    {
        $moderation = 'href="'.route('moderation.index').'"';
        $agency = 'href="'.route('agency.index').'"';
        $admin = 'href="'.route('filament.admin.resources.users.index').'"';

        $this->actingAs($this->userWithRole('moderator'))->get('/')
            ->assertSee($moderation, false)->assertDontSee($agency, false)->assertDontSee($admin, false);

        $this->actingAs($this->userWithRole('instansi'))->get('/')
            ->assertSee($agency, false)->assertDontSee($moderation, false)->assertDontSee($admin, false);

        $this->actingAs($this->userWithRole('admin'))->get('/')
            ->assertSee($moderation, false)->assertSee($agency, false)->assertSee($admin, false);
    }
}
