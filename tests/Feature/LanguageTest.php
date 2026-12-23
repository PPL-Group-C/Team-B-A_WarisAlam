<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Register;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_registration_are_in_indonesian(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Masuk ke akun Anda')->assertDontSee('Sign in');
        $this->get('/admin/register')->assertOk()->assertSee('Kata sandi')->assertDontSee('Sign up');
    }

    /** Negative: a wrong form must also answer in Indonesian. */
    public function test_form_errors_are_in_indonesian(): void
    {
        Livewire::test(Register::class)
            ->fillForm(['name' => '', 'email' => 'bukan-email'])
            ->call('register')
            ->assertSee('wajib diisi')
            ->assertSee('harus berupa alamat email yang valid')
            ->assertDontSee('field is required');
    }
}
