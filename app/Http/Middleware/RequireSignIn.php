<?php

namespace App\Http\Middleware;

use App\Support\SignIn;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adopsi dan check-in (PBI-37/38) hanya untuk akun yang masuk dan aktif.
 * Tamu diarahkan ke halaman masuk, lalu kembali ke halaman situs.
 */
class RequireSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            $back = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();
            $login = SignIn::url();

            if ($request->expectsJson() || ! $login) {
                abort(401, 'Silakan masuk terlebih dahulu.');
            }

            $request->session()->put('url.intended', $back);

            return redirect()->to($login);
        }

        abort_if($user->is_active === false, 403, 'Akun kamu sedang dinonaktifkan.');

        return $next($request);
    }
}
