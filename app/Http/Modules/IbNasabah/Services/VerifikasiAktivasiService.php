<?php

namespace App\Http\Modules\IbNasabah\Services;

use App\Http\Modules\Nasabah\Models\Nasabah;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Hasil verifikasi aktivasi langkah 1 yang dibawa ke langkah 2.
 *  - Request dengan sesi (provita-ib): disimpan di sesi, seperti semula.
 *  - Request tanpa sesi (aplikasi mobile): token acak `aktivasi_token`; server hanya menyimpan
 *    hash-nya di cache. Token dihapus setelah aktivasi berhasil.
 * Keduanya tidak bisa saling menggantikan: `aktivasi_token` diabaikan pada request dengan sesi.
 */
class VerifikasiAktivasiService
{
    public const KUNCI_SESI = 'ib_aktivasi';

    public const FIELD_TOKEN = 'aktivasi_token';

    /**
     * @param  string|null  $kodeId  id kode aktivasi yang diverifikasi (bukan kodenya)
     * @return array{berlaku_sampai: string, aktivasi_token?: string}
     */
    public function simpan(Request $request, Nasabah $nasabah, ?string $kodeId = null): array
    {
        $berlakuSampai = now()->addMinutes((int) config('ib.aktivasi_menit', 15));
        $data = ['nasabah_id' => $nasabah->id, 'kode_id' => $kodeId, 'berlaku_sampai' => $berlakuSampai->toIso8601String()];

        if ($request->hasSession()) {
            $request->session()->put(self::KUNCI_SESI, $data);

            return ['berlaku_sampai' => $data['berlaku_sampai']];
        }

        $token = Str::random(64);
        Cache::put($this->kunci($token), $data, $berlakuSampai);

        return ['berlaku_sampai' => $data['berlaku_sampai'], self::FIELD_TOKEN => $token];
    }

    /**
     * Nasabah (dan kode aktivasi) yang sudah diverifikasi, atau null bila belum/kedaluwarsa.
     *
     * @return array{nasabah_id: string, kode_id: string|null}|null
     */
    public function hasil(Request $request): ?array
    {
        $token = $request->input(self::FIELD_TOKEN);

        $data = match (true) {
            $request->hasSession() => $request->session()->get(self::KUNCI_SESI),
            is_string($token) && $token !== '' => Cache::get($this->kunci($token)),
            default => null,
        };

        if (! is_array($data) || Carbon::parse($data['berlaku_sampai'])->isPast()) {
            return null;
        }

        return ['nasabah_id' => $data['nasabah_id'], 'kode_id' => $data['kode_id'] ?? null];
    }

    /**
     * Batalkan verifikasi di sesi (cek ulang gagal, atau langkah 2 ditolak). Token mobile tidak
     * disentuh: hanya hangus karena waktu atau dipakai().
     */
    public function lupakanSesi(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::KUNCI_SESI);
        }
    }

    /**
     * Aktivasi berhasil: verifikasi tidak bisa dipakai lagi.
     */
    public function dipakai(Request $request): void
    {
        $this->lupakanSesi($request);

        $token = $request->input(self::FIELD_TOKEN);

        if (! $request->hasSession() && is_string($token)) {
            Cache::forget($this->kunci($token));
        }
    }

    protected function kunci(string $token): string
    {
        return 'ib-aktivasi-token|'.hash('sha256', $token);
    }
}
