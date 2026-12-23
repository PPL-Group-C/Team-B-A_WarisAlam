<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Alamat halaman masuk. Belum ada halaman login khusus warga, jadi selama
 * route "login" belum dibuat dipakai halaman masuk panel (Filament).
 */
final class SignIn
{
    public static function url(): ?string
    {
        foreach (['login', 'filament.admin.auth.login'] as $name) {
            if (Route::has($name)) {
                return route($name);
            }
        }

        return null;
    }
}
