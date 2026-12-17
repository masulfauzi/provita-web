<?php

use App\Http\Middleware\AutentikasiNasabah;
use App\Http\Middleware\GunakanSesiNasabah;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\KenaliTokenNasabah;
use App\Http\Middleware\PastikanPerangkatTerdaftar;
use App\Http\Middleware\ValidasiCsrf;
use App\Http\Middleware\WajibSesiNasabah;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Di hosting, HTTPS diterminasi oleh proxy (Cloudflare/panel); percayai header X-Forwarded-*
        // agar redirect & URL yang dibuat Laravel memakai https, bukan http.
        $middleware->trustProxies(at: '*');

        // Cookie XSRF panel terpisah dari IB agar tidak saling menimpa (lihat ValidasiCsrf).
        $middleware->web(replace: [ValidateCsrfToken::class => ValidasiCsrf::class]);

        $middleware->web(append: [
            PastikanPerangkatTerdaftar::class,
            HandleInertiaRequests::class,
        ]);

        // Internet Banking nasabah: Sanctum SPA (cookie sesi) untuk origin di SANCTUM_STATEFUL_DOMAINS,
        // dengan cookie sesi sendiri (GunakanSesiNasabah harus jalan sebelum StartSession).
        $middleware->prepend(GunakanSesiNasabah::class);
        $middleware->statefulApi();
        $middleware->api(append: [HeaderKeamanan::class]);
        $middleware->alias([
            'ib.sesi' => WajibSesiNasabah::class,
        ]);

        // Token dikenali sebelum throttle agar batas `ib*` dihitung per akun, bukan per IP.
        $middleware->group('auth.nasabah', [KenaliTokenNasabah::class, AutentikasiNasabah::class]);
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: KenaliTokenNasabah::class);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Isian yang tidak boleh tersimpan di sesi (old input) saat validasi gagal.
        $exceptions->dontFlash(['kode_aktivasi', 'aktivasi_token', 'password_lama']);

        // Halaman error 403/404/500 dirender oleh Inertia (bukan Blade) untuk request web.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            if ($request->expectsJson() || ! in_array($status, [403, 404, 419, 500, 503])) {
                return $response;
            }

            if ($status === 419) {
                return back()->with('error', 'Sesi telah berakhir, silakan coba lagi.');
            }

            if ($status === 500 && app()->hasDebugModeEnabled()) {
                return $response;
            }

            return Inertia::render('Error', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
