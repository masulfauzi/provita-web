<?php

namespace App\Http\Modules\IbNasabah\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\IbNasabah\Exceptions\AktivasiTidakTersedia;
use App\Http\Modules\IbNasabah\Exceptions\KodeAktivasiTidakBerlaku;
use App\Http\Modules\IbNasabah\Requests\AktivasiRequest;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\BatasPasswordService;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\IbNasabah\Services\VerifikasiAktivasiService;
use App\Http\Modules\IbNasabah\Support\BatasPercobaan;
use App\Http\Modules\Nasabah\Models\Nasabah;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Aktivasi Internet Banking oleh nasabah sendiri:
 *  1. POST /aktivasi/cek  — NISN (siswa) / No. nasabah (guru, karyawan) + nomor rekening. Nasabah
 *     lembaga tidak bisa memakai Internet Banking: dijawab 422 PESAN_LEMBAGA setelah datanya cocok.
 *  2. POST /aktivasi      — data pribadi + No. HP (ID login) + password, dalam sesi yang sama (web)
 *     atau dengan `aktivasi_token` dari langkah 1 (aplikasi mobile tanpa sesi).
 * Bila IB_KODE_AKTIVASI_WAJIB menyala, langkah 1 juga meminta `kode_aktivasi` dari teller.
 * Sesudahnya nasabah login dengan No. HP + password.
 */
class AktivasiNasabahController extends Controller
{
    public const KUNCI_SESI = VerifikasiAktivasiService::KUNCI_SESI;

    public const BATAS_GAGAL = 5;

    public const PESAN_GAGAL = 'NISN/No. nasabah atau nomor rekening tidak cocok.';

    public const PESAN_GAGAL_KODE = 'Data aktivasi tidak cocok. Periksa NISN/No. nasabah, nomor rekening, dan kode aktivasi.';

    public const PESAN_KODE_KOSONG = 'Kode aktivasi wajib diisi. Minta kode ke teller Bank Mini.';

    public const PESAN_LEMBAGA = 'Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga. Hubungi teller Bank Mini.';

    public function __construct(
        protected AkunNasabahService $akun,
        protected VerifikasiAktivasiService $verifikasi,
        protected KodeAktivasiService $kode,
        protected BatasPasswordService $password,
    ) {}

    public function cek(Request $request): JsonResponse
    {
        $wajibKode = $this->kode->wajib();

        $data = $request->validate([
            'identitas' => ['required', 'string', 'max:50'],
            'no_rekening' => ['required', 'string', 'max:50'],
            // Saklar mati: field ini tidak dibaca sama sekali.
            ...($wajibKode ? ['kode_aktivasi' => [$this->kodeTerisi()]] : []),
        ], [
            'identitas.required' => 'NISN / No. nasabah wajib diisi.',
            'no_rekening.required' => 'Nomor rekening wajib diisi.',
        ]);

        $batas = $this->batas($data['identitas'], $request->ip(), $wajibKode);
        $batas->ambil();

        $nasabah = $this->akun->cariNasabahAktivasi($data['identitas'], $data['no_rekening']);

        // Collation database menyamakan mis. angka lebar (０) dengan angka biasa; tanpa pemeriksaan
        // ini batas per identitas bisa dihindari dengan mengganti bentuk penulisannya.
        if ($nasabah && $wajibKode && ! $this->identitasPersis($nasabah, $data['identitas'])) {
            $nasabah = null;
        }

        $sudahAktif = (bool) $nasabah?->akunIb()->exists();
        $kode = $nasabah && $wajibKode && ! $sudahAktif ? $this->kode->cocok($nasabah, $data['kode_aktivasi']) : null;

        if (! $nasabah || ($wajibKode && ! $sudahAktif && ! $kode)) {
            $this->verifikasi->lupakanSesi($request);
            $pesan = $wajibKode ? self::PESAN_GAGAL_KODE : self::PESAN_GAGAL;

            return response()->json([
                'message' => $pesan,
                'errors' => ['identitas' => [$pesan]],
                'sisa_percobaan' => $batas->sisa(),
            ], 422);
        }

        $batas->lupakan();

        // Hanya setelah identitas, rekening (dan kode, bila wajib) cocok, sehingga penebak tidak
        // mendapat informasi apa pun; percobaannya diperlakukan sama dengan verifikasi berhasil.
        if ($nasabah->isLembaga()) {
            $this->verifikasi->lupakanSesi($request);

            return response()->json([
                'message' => self::PESAN_LEMBAGA,
                'errors' => ['identitas' => [self::PESAN_LEMBAGA]],
            ], 422);
        }

        if ($sudahAktif) {
            return $this->sudahAktivasi();
        }

        return response()->json(['data' => [
            'nama' => $nasabah->nama,
            'kelas' => $nasabah->kelas,
            'jenis_nasabah' => $nasabah->jenis,
            'wajib_wali' => $nasabah->jenis === 'siswa',
            ...$this->verifikasi->simpan($request, $nasabah, $kode?->id),
        ]]);
    }

    public function simpan(AktivasiRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $akun = $this->akun->aktivasi($request->nasabah(), $data, $request->kodeId());
        } catch (KodeAktivasiTidakBerlaku|AktivasiTidakTersedia) {
            $request->tolakVerifikasi();
        }

        if (! $akun) {
            $this->verifikasi->lupakanSesi($request);

            return $this->sudahAktivasi();
        }

        $this->verifikasi->dipakai($request);
        // Nasabah yang terkunci karena lupa password lalu direset bisa langsung login.
        $this->password->login($akun->no_hp, $request->ip())->lupakan();

        return response()->json([
            'message' => 'Aktivasi berhasil. Silakan masuk menggunakan No. HP dan password Anda.',
            'data' => ['no_hp' => $akun->no_hp],
        ], 201);
    }

    /**
     * 5 gagal per menit per identitas + IP. Saat kode wajib ditambah batas per identitas dari semua
     * IP, dihitung dari identitas yang diketik sehingga sama untuk yang terdaftar maupun tidak.
     */
    protected function batas(string $identitas, ?string $ip, bool $wajibKode): BatasPercobaan
    {
        return new BatasPercobaan([
            ['kunci' => 'ib-aktivasi|'.Str::lower(trim($identitas)).'|'.$ip, 'maks' => self::BATAS_GAGAL, 'detik' => 60],
            ...($wajibKode ? [[
                'kunci' => 'ib-aktivasi|'.$this->akun->bakuIdentitas($identitas),
                'maks' => max(1, (int) config('ib.kode_aktivasi.maks_gagal')),
                'detik' => 60 * max(1, (int) config('ib.kode_aktivasi.menit_gagal')),
            ]] : []),
        ], 'Terlalu banyak percobaan aktivasi.');
    }

    protected function identitasPersis(Nasabah $nasabah, string $identitas): bool
    {
        $baku = $this->akun->bakuIdentitas($identitas);

        return $baku !== '' && in_array($baku, [
            $this->akun->bakuIdentitas($nasabah->nisn),
            $this->akun->bakuIdentitas($nasabah->nomor),
        ], true);
    }

    /**
     * Aturan implisit (tetap jalan saat field tidak dikirim): kode berisi sesuatu selain spasi/strip.
     */
    protected function kodeTerisi(): ValidationRule
    {
        return new class($this->kode) implements ValidationRule
        {
            public bool $implicit = true;

            public function __construct(protected KodeAktivasiService $kode) {}

            public function validate(string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void
            {
                if ($this->kode->normalisasi($value) === '') {
                    $fail(AktivasiNasabahController::PESAN_KODE_KOSONG);
                }
            }
        };
    }

    protected function sudahAktivasi(): JsonResponse
    {
        return response()->json([
            'message' => 'Akun sudah diaktivasi. Silakan masuk dengan No. HP dan password. Lupa password atau ganti No. HP? Hubungi teller.',
            'kode' => 'SUDAH_AKTIVASI',
        ], 409);
    }
}
