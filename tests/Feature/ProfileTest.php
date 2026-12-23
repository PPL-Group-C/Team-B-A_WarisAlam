<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use Filament\Auth\Notifications\VerifyEmailChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** PBI-03 (FR-04): view and edit your own profile. */
class ProfileTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Notification::fake();
        $this->user = $this->userWithRole('warga', ['is_active' => true]);
        $this->user->forceFill(['reputation_points' => 120])->save();
        $this->actingAs($this->user);
    }

    public function test_every_role_can_open_the_page_and_only_citizens_see_points(): void
    {
        $this->get('/')->assertSee('href="'.route('filament.admin.auth.profile').'"', false);
        $this->get('/admin/profile')->assertOk()->assertSee('Poin reputasi')->assertSee('Relawan Pratama');

        foreach (['moderator', 'instansi', 'admin'] as $role) {
            $this->actingAs($this->userWithRole($role, ['is_active' => true]))
                ->get('/admin/profile')->assertOk()->assertDontSee('Poin reputasi');
        }
    }

    public function test_name_photo_and_password_are_saved(): void
    {
        $this->save(['name' => 'Nama Baru', 'avatar_path' => UploadedFile::fake()->image('a.jpg')])->assertHasNoFormErrors();

        $first = $this->user->fresh()->avatar_path;
        $this->assertSame('Nama Baru', $this->user->fresh()->name);
        Storage::disk('public')->assertExists($first);

        // A new photo replaces the old file.
        $this->save(['avatar_path' => UploadedFile::fake()->image('b.png')])->assertHasNoFormErrors();
        $second = $this->user->fresh()->avatar_path;
        $this->assertSame([$second], Storage::disk('public')->allFiles('avatars'));

        $this->save(['password' => 'kata-sandi-baru', 'passwordConfirmation' => 'kata-sandi-baru', 'currentPassword' => 'password'])
            ->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('kata-sandi-baru', $this->user->fresh()->password));

        $this->user->fresh()->delete();
        Storage::disk('public')->assertMissing($second);
    }

    public function test_new_email_counts_only_after_it_is_confirmed(): void
    {
        $old = $this->user->email;
        $this->save(['email' => 'baru@example.com', 'currentPassword' => 'password'])->assertHasNoFormErrors();
        $this->assertSame($old, $this->user->fresh()->email);

        $link = null;
        Notification::assertSentOnDemand(VerifyEmailChange::class, function ($email) use (&$link) {
            $link = $email->url;

            return true;
        });
        $this->get($link)->assertRedirect();
        $this->assertSame('baru@example.com', $this->user->fresh()->email);
    }

    public function test_wrong_input_is_refused(): void
    {
        User::factory()->create(['email' => 'dipakai@example.com']);

        $this->save(['name' => ''])->assertHasFormErrors(['name']);
        $this->save(['email' => 'dipakai@example.com', 'currentPassword' => 'password'])->assertHasFormErrors(['email']);
        $this->save(['password' => 'kata-sandi-baru', 'passwordConfirmation' => 'kata-sandi-baru', 'currentPassword' => 'salah'])
            ->assertHasFormErrors(['currentPassword']);
        $this->save(['avatar_path' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertHasFormErrors(['avatar_path']);

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
        $this->assertNull($this->user->fresh()->avatar_path);
    }

    public function test_nobody_can_give_themselves_rights_or_remove_files_of_others(): void
    {
        Storage::disk('public')->put('avatars/999/lain.jpg', 'x');

        Livewire::test(EditProfile::class)
            ->set('data.is_active', false)->set('data.reputation_points', 9999)->set('data.avatar_path', ['avatars/999/lain.jpg'])
            ->call('save');
        $this->save(['avatar_path' => UploadedFile::fake()->image('a.jpg')]);

        $this->assertTrue($this->user->fresh()->is_active);
        $this->assertSame(120, (int) $this->user->fresh()->reputation_points);
        Storage::disk('public')->assertExists('avatars/999/lain.jpg');
    }

    public function test_guests_and_deactivated_accounts_are_kept_out(): void
    {
        $this->user->update(['is_active' => false]);
        $this->get('/admin/profile')->assertForbidden();

        auth()->logout();
        $this->get('/admin/profile')->assertRedirect(route('filament.admin.auth.login'));
    }

    private function save(array $data)
    {
        $this->travel(2)->minutes(); // Filament limits how often a profile is saved

        return Livewire::test(EditProfile::class)->fillForm($data)->call('save');
    }
}
