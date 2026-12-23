<?php

namespace Tests\Browser;

use App\Models\User;
use Filament\Facades\Filament;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\DuskTestCase;

/**
 * PBI #01 (verify the email address), #02 (forgotten password) and #03 (own profile).
 *
 * Run against a *_dusk database: php artisan dusk --filter=PBI01_AccountTest
 */
class PBI01_AccountTest extends DuskTestCase
{
    use ModerationTestData;

    private const EMAIL = 'akun-baru@dusk.test';

    protected function tearDown(): void
    {
        User::where('email', self::EMAIL)->get()->each->delete();

        parent::tearDown();
    }

    public function test_new_account_reports_only_after_the_emailed_link(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/laporan/baru')->waitForText('Masuk ke akun Anda')
                ->visit('/admin/register')->waitFor('input[type="email"]')
                ->type('[id="form.name"]', 'Akun Baru')
                ->type('[id="form.email"]', self::EMAIL)
                ->type('[id="form.password"]', 'rahasia-123')
                ->type('[id="form.passwordConfirmation"]', 'rahasia-123')
                ->press('Buat akun')
                ->waitForLocation('/admin/email-verification/prompt', 15)
                ->assertSee(self::EMAIL)
                ->screenshot('evidence/PBI01_AccountTest-verifikasi');

            // The same signed link that is in the email.
            Filament::setCurrentPanel('admin');
            $browser->visit(Filament::getVerifyEmailUrl(User::firstWhere('email', self::EMAIL)))
                ->waitForLocation('/laporan/baru', 15);
        });
    }

    public function test_citizen_changes_their_name(): void
    {
        $user = $this->userWithRole('warga', ['is_active' => true, 'email' => self::EMAIL]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/map')->click('.wa-account summary')->clickLink('Profil')
                ->waitFor('[id="form.name"]')
                ->assertSee('Poin reputasi')
                ->type('[id="form.name"]', 'Nama Diganti')
                ->press('Simpan')
                ->waitForText('Disimpan', 10);
        });

        $this->assertSame('Nama Diganti', $user->fresh()->name);
    }

    /** Negative */
    public function test_reset_link_is_not_sent_to_an_unknown_address(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/admin/login')->waitForText('Lupa kata sandi?')->clickLink('Lupa kata sandi?')
                ->waitForText('Kirim email')
                ->type('input[type="email"]', 'tidak-ada@dusk.test')
                ->press('Kirim email')
                ->waitForText('Tidak ada akun dengan alamat email itu.', 10)
                ->assertPathIs('/admin/password-reset/request');
        });
    }
}
