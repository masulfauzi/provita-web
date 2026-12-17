<?php

namespace App\Http\Modules\IbNasabah\Services;

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Support\BatasPercobaan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Batas menebak password nasabah, saat login maupun saat password diminta ulang.
 */
class BatasPasswordService
{
    public const GAGAL_PER_MENIT = 5;

    public function __construct(protected AkunNasabahService $akun) {}

    /**
     * Login web dan token dihitung bersama: per No. HP + IP, dan per No. HP dari semua IP. Kuncinya
     * No. HP yang diketik, terdaftar atau tidak, agar tidak membocorkan nomor mana yang punya akun.
     */
    public function login(string $noHp, ?string $ip): BatasPercobaan
    {
        return new BatasPercobaan([
            ['kunci' => $this->kunciHp($noHp).'|'.$ip, 'maks' => self::GAGAL_PER_MENIT, 'detik' => 60],
            $this->perAkun($this->kunciHp($noHp)),
        ], 'Terlalu banyak percobaan login.');
    }

    /**
     * Ganti password, ganti No. HP, dan hapus akun dihitung bersama. Terpisah dari batas login,
     * supaya orang lain yang salah login tidak mengunci nasabah yang sudah masuk.
     */
    public function konfirmasi(AkunNasabah $akun): BatasPercobaan
    {
        return new BatasPercobaan([$this->perAkun('ib-konfirmasi|'.$akun->id)], 'Terlalu banyak percobaan password.');
    }

    /**
     * Hash::check dengan beban yang sama saat akun tidak ada, agar lama respons tidak membedakan
     * No. HP terdaftar dan tidak.
     */
    public function cocok(#[SensitiveParameter] string $password, ?AkunNasabah $akun): bool
    {
        // Hash bcrypt yang sah bentuknya tetapi bukan hasil password apa pun yang diketahui.
        $pembanding = sprintf('$2y$%02d$', (int) config('hashing.bcrypt.rounds', 12)).str_repeat('A', 21).'.'.str_repeat('A', 30).'.';

        return Hash::check($password, $akun?->password ?? $pembanding) && $akun !== null;
    }

    /**
     * @return array{kunci: string, maks: int, detik: int}
     */
    protected function perAkun(string $kunci): array
    {
        return [
            'kunci' => $kunci,
            'maks' => max(1, (int) config('ib.batas_password.maks_gagal')),
            'detik' => 60 * max(1, (int) config('ib.batas_password.menit')),
        ];
    }

    protected function kunciHp(string $noHp): string
    {
        $baku = $this->akun->normalisasiHp($noHp);

        return 'ib-login|'.($baku !== '' ? $baku : Str::lower(trim($noHp)));
    }
}
