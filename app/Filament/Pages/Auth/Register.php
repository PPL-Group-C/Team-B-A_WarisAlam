<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Register as BaseRegister;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

/** Public sign-up: a new account is always an active citizen. Staff accounts are made by an admin. */
class Register extends BaseRegister
{
    protected function handleRegistration(array $data): Model
    {
        $user = parent::handleRegistration([...$data, 'is_active' => true]);
        $user->assignRole(Role::findOrCreate('warga', 'web'));

        return $user;
    }
}
