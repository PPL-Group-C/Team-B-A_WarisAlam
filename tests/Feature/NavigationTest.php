<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\HeritageSiteFactory;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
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
        $statistics = 'href="'.route('filament.admin.pages.dashboard').'"';

        $this->actingAs($this->userWithRole('moderator'))->get('/')
            ->assertSee($moderation, false)->assertDontSee($agency, false)->assertDontSee($statistics, false);

        $this->actingAs($this->userWithRole('instansi'))->get('/')
            ->assertSee($agency, false)->assertSee($statistics, false)->assertDontSee($moderation, false);

        $this->actingAs($this->userWithRole('admin'))->get('/')
            ->assertSee($moderation, false)->assertSee($agency, false)->assertSee($statistics, false);
    }

    public function test_every_page_has_the_same_menu_without_dead_or_forbidden_links(): void
    {
        $site = HeritageSiteFactory::new()->create();
        $pages = ['/', '/map', '/laporan', '/laporan/baru', '/poin', "/sites/{$site->id}"];

        foreach (['moderator' => '/moderasi', 'instansi' => '/instansi'] as $role => $staffPage) {
            $this->actingAs($this->userWithRole($role, ['is_active' => true]));

            $menus = array_map(fn (string $page) => $this->menuLinks($page), [...$pages, $staffPage]);
            $this->assertCount(1, array_unique($menus, SORT_REGULAR), "The menu differs between pages for {$role}.");

            foreach ($menus[0] as $link) {
                $this->get($link)->assertOk();
            }
        }
    }

    public function test_pages_use_words_instead_of_arrows_and_dots(): void
    {
        foreach (File::allFiles([resource_path('views'), resource_path('js'), lang_path()]) as $file) {
            $this->assertDoesNotMatchRegularExpression('/[→←•·«»]|&(rarr|larr|bull|middot|laquo|raquo);/u', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_user_can_log_out_from_every_page(): void
    {
        $logout = 'action="'.route('logout').'"';

        $this->get('/')->assertDontSee($logout, false)->assertDontSee('Relawan</span>', false); // a guest must not look logged in

        $this->actingAs($this->userWithRole('admin'));
        foreach (['/', '/map', '/laporan/baru', '/moderasi', '/instansi'] as $page) {
            $this->get($page)->assertSee($logout, false)->assertSee('Keluar');
        }

        $this->actingAs(User::factory()->create(['is_active' => false]));
        $this->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_admin_returns_to_the_admin_page_opened_before_login(): void
    {
        $admin = $this->userWithRole('admin', ['is_active' => true]);
        $this->get('/admin/users/create')->assertRedirect(route('filament.admin.auth.login'));

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect(url('/admin/users/create'));
    }

    public function test_each_role_lands_on_its_own_page_after_login(): void
    {
        foreach ([
            'superadmin' => '/admin/users',
            'admin' => '/admin/users',
            'moderator' => '/moderasi',
            'instansi' => '/instansi',
            'warga' => '/',
        ] as $role => $page) {
            $user = $this->userWithRole($role, ['is_active' => true]);

            Livewire::test(Login::class)
                ->fillForm(['email' => $user->email, 'password' => 'password'])
                ->call('authenticate')
                ->assertRedirect(url('/admin'));

            $this->get('/admin')->assertRedirect(url($page));
            $this->get($page)->assertOk();
            $this->post(route('logout'));
        }
    }

    public function test_header_search_opens_the_map(): void
    {
        $this->get('/')
            ->assertSee('<form method="GET" action="'.route('map.index').'" role="search"', false)
            ->assertSee('name="q"', false);
    }

    public function test_unknown_page_keeps_the_menu_and_the_login(): void
    {
        $this->get('/halaman-salah')->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertSee('Masuk');
        $this->getJson('/halaman-salah')->assertNotFound()->assertHeader('content-type', 'application/json');

        $this->actingAs($this->userWithRole('moderator'))->get('/halaman-salah')
            ->assertNotFound()->assertSee('Keluar')->assertSee(route('moderation.index'));
        $this->get('/laporan/999999')->assertNotFound()->assertSee('Halaman tidak ditemukan');
    }

    /** @return list<string> */
    private function menuLinks(string $page): array
    {
        $html = $this->get($page)->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<nav[^>]*aria-label="Menu utama".*?</nav>~s', $html, $nav), $page);
        preg_match_all('~href="([^"]*)"~', $nav[0], $links);

        return $links[1];
    }
}
