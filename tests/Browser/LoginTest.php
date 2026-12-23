<?php

namespace Tests\Browser;

use App\Models\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

class LoginTest extends DuskTestCase
{
    /**
     * Skenario pengujian login sukses sebagai admin WarisAlam.
     *
     * @group Login
     */
    #[Group('Login')]
    public function testLogin(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();

            $browser->visit('/admin/login')
                ->waitForText('Masuk ke akun Anda')
                ->type('input[type="email"]', 'admin@warisalam.test')
                ->type('input[type="password"]', 'password')
                ->press('Masuk')
                ->waitForLocation('/admin/users', 10)
                ->assertPathIs('/admin/users')
                ->assertSee('WarisAlam');
        });
    }

    /**
     * Skenario pengujian kegagalan login untuk akun nonaktif (PBI #04).
     *
     * @group InactiveLogin
     */
    #[Group('InactiveLogin')]
    public function testInactiveUserCannotLogin(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();

            $browser->visit('/admin/login')
                ->waitForText('Masuk ke akun Anda')
                ->type('input[type="email"]', 'usertest@warisalam.test')
                ->type('input[type="password"]', 'password')
                ->press('Masuk')
                ->pause(2000)
                ->assertPathIs('/admin/login');
        });
    }

    /**
     * Skenario pengujian admin mengelola akun dan yurisdiksi wilayah (PBI #04, #05, #06).
     *
     * @group UserManagement
     */
    #[Group('UserManagement')]
    public function testAdminCanAccessUserManagement(): void
    {
        $admin = User::where('email', 'admin@warisalam.test')->first();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/admin/users')
                ->waitForText('Tambah akun, atur peran', 10)
                ->assertSee('Tambah akun, atur peran');
        });
    }
}
