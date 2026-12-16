<?php

namespace Tests\Concerns;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Akun uji dengan role spatie (moderator, instansi, admin, warga).
 * Akses moderasi dan halaman instansi ditentukan oleh role, bukan alamat email.
 */
trait CreatesRoleUsers
{
    /** @param  list<string>  $provinces  wilayah tugas (hanya untuk role instansi) */
    protected function userWithRole(string $role, array $attributes = [], array $provinces = []): User
    {
        Role::findOrCreate($role, 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        foreach ($provinces as $province) {
            $user->provinces()->create(['province' => $province]);
        }

        return $user;
    }
}
