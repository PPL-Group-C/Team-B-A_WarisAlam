<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\Models\Role;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $name = config('superadmin.name');
        $email = config('superadmin.email');
        $password = config('superadmin.password');

        if (blank($name) || blank($email) || blank($password)) {
            throw new RuntimeException('Superadmin credentials are missing.');
        }

        $role = Role::firstOrCreate([
            'name' => 'superadmin',
            'guard_name' => 'web',
        ]);

        $superAdmin = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'is_active' => true,
            ]
        );

        $superAdmin->forceFill([
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        $superAdmin->syncRoles([$role]);
    }
}
