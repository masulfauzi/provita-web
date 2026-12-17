<?php

namespace App\Http\Middleware;

use App\Http\Modules\IbNasabah\Services\TokenNasabahService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token aplikasi mobile → akun pada guard `nasabah`, sehingga controller, request, dan
 * rate limiter `ib*` memakai akun yang sama seperti login cookie. Harus jalan sebelum throttle
 * (lihat priority di bootstrap/app.php) agar batasnya per akun, bukan per IP. Middleware ini
 * tidak menolak request; penolakan (401) ada di AutentikasiNasabah.
 *
 * Login cookie didahulukan: token hanya dipakai bila request tidak membawa sesi yang sudah login.
 */
class KenaliTokenNasabah
{
    public function __construct(protected TokenNasabahService $token) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('nasabah');

        if ($request->hasSession() && $guard->check()) {
            return $next($request);
        }

        // Tanpa sesi, identitas hanya boleh berasal dari token request ini.
        $guard->forgetUser();

        if ($akun = $this->token->kenali($request->bearerToken())) {
            $guard->setUser($akun);
        }

        return $next($request);
    }
}
