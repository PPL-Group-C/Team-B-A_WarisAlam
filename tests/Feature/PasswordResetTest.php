<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordEmail;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** PBI-02 (FR-03): a new password through a link in an email. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->user = User::factory()->create(['is_active' => true]);
    }

    public function test_user_sets_a_new_password_through_the_emailed_link(): void
    {
        $this->get('/admin/login')->assertSee(route('filament.admin.auth.password-reset.request'), false);
        $this->get(route('filament.admin.auth.password-reset.request'))->assertOk()->assertSee('Lupa kata sandi?');

        $this->requestLink($this->user->email)->assertNotified('Tautan untuk mengganti kata sandi sudah dikirim ke email Anda.');

        $email = Notification::sent($this->user, ResetPasswordEmail::class)->sole();
        $this->get($email->url)->assertOk();
        $this->assertSame('Ganti kata sandi Anda', $email->toMail($this->user)->subject);
        $this->assertStringContainsString('Tautan ini berlaku selama 60 menit.', $email->toMail($this->user)->render());

        $this->resetWith($email->token);
        $this->assertTrue(Hash::check('kata-sandi-baru', $this->user->fresh()->password));

        // The same link does not work twice.
        $this->resetWith($email->token, 'percobaan-kedua')->assertNotified('Tautan ini tidak berlaku lagi. Minta tautan baru.');
        $this->assertTrue(Hash::check('kata-sandi-baru', $this->user->fresh()->password));
    }

    public function test_no_link_for_unknown_or_deactivated_accounts(): void
    {
        $this->requestLink('tidak-ada@example.com')->assertNotified('Tidak ada akun dengan alamat email itu.');

        $this->user->update(['is_active' => false]);
        $this->requestLink($this->user->email);

        Notification::assertNothingSent();
    }

    public function test_wrong_token_and_changed_link_are_refused(): void
    {
        $this->resetWith('token-palsu')->assertNotified('Tautan ini tidak berlaku lagi. Minta tautan baru.');
        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));

        $this->get('/admin/password-reset/reset?email='.$this->user->email.'&token=palsu')->assertForbidden();
    }

    private function requestLink(string $email)
    {
        return Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $email])->call('request');
    }

    private function resetWith(string $token, string $password = 'kata-sandi-baru')
    {
        return Livewire::test(ResetPassword::class, ['email' => $this->user->email, 'token' => $token])
            ->fillForm(['password' => $password, 'passwordConfirmation' => $password])
            ->call('resetPassword');
    }
}
