<?php

namespace App\Http\Middleware;

use App\Http\Modules\IbNasabah\Services\VerifikasiAktivasiService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoint publik IB yang menyimpan status di sesi (login, aktivasi). Sesi & CSRF hanya ada untuk
 * origin di SANCTUM_STATEFUL_DOMAINS (frontend IB); request lain dijawab 419, sama dengan CSRF
 * kedaluwarsa, agar frontend mengambil ulang csrf-cookie.
 *
 * Aktivasi juga melayani aplikasi mobile tanpa sesi: langkah 1 bila `identitas` dikirim, langkah 2
 * bila `aktivasi_token` dikirim. Ini tidak melemahkan CSRF: request tanpa sesi tidak membaca cookie
 * sama sekali, dan request dengan sesi tetap melewati ValidasiCsrf. Login cookie selalu butuh sesi.
 */
class WajibSesiNasabah
{
    /** Nama route => field yang menandai request tanpa sesi dari aplikasi mobile. */
    protected const TANPA_SESI = [
        'ib.aktivasi.cek' => 'identitas',
        'ib.aktivasi' => VerifikasiAktivasiService::FIELD_TOKEN,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $penanda = self::TANPA_SESI[$request->route()?->getName()] ?? null;

        if (! $request->hasSession() && ! ($penanda && $request->has($penanda))) {
            return response()->json([
                'message' => 'Permintaan harus dari aplikasi Internet Banking (sesi/CSRF tidak tersedia).',
            ], 419);
        }

        return $next($request);
    }
}
