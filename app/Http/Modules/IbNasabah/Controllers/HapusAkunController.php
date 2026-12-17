<?php

namespace App\Http\Modules\IbNasabah\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Requests\HapusAkunRequest;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class HapusAkunController extends Controller
{
    public const PESAN = 'Akun login Internet Banking Anda sudah dihapus. Rekening tabungan dan data transaksi Anda tetap tersimpan di bank. Anda bisa aktivasi lagi kapan saja.';

    public const PESAN_WAJIB_KODE = 'Akun login Internet Banking Anda sudah dihapus. Rekening tabungan dan data transaksi Anda tetap tersimpan di bank. Untuk aktivasi lagi, minta kode aktivasi baru ke teller Bank Mini.';

    /**
     * Nasabah menghapus akun login-nya sendiri (syarat toko aplikasi). Data bank tidak disentuh.
     */
    public function __invoke(HapusAkunRequest $request, AkunNasabahService $service, KodeAktivasiService $kode): JsonResponse
    {
        /** @var AkunNasabah $akun */
        $akun = $request->user('nasabah');

        $service->hapusAkun($akun, $request->ip());

        if (! $akun->tokenAktif()) {
            // Bukan logout(): logout() bisa menyimpan remember token ke akun yang sudah dihapus.
            Auth::guard('nasabah')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => $kode->wajib() ? self::PESAN_WAJIB_KODE : self::PESAN]);
    }
}
