<?php

namespace Tests\Browser;

use App\Models\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

class SuperAdminTest extends DuskTestCase
{
    #[Group('SuperAdmin')]
    public function test_superadmin_can_open_user_management(): void
    {
        $superAdmin = User::where('email', config('superadmin.email'))->firstOrFail();

        $this->browse(function (Browser $browser) use ($superAdmin) {
            $browser->loginAs($superAdmin)
                ->visit('/admin/users')
                ->waitForText('Tambah akun, atur peran', 10)
                ->assertSee('Tambah akun, atur peran')
                ->assertSee('Tambah Pengguna Baru')
                ->assertDontSee('Pengangkatan pengguna menjadi admin harus dilakukan oleh superadmin.');
        });
    }

    #[Group('SuperAdmin')]
    public function test_admin_is_told_superadmin_must_assign_admin_role(): void
    {
        $admin = User::where('email', 'admin@warisalam.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/admin/users')
                ->waitForText('Tambah akun, atur peran', 10)
                ->assertSee('Pengangkatan pengguna menjadi admin harus dilakukan oleh superadmin.')
                ->assertSee('Tambah Pengguna Baru');
        });
    }
}
