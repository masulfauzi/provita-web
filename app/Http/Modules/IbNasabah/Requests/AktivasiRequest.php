<?php

namespace App\Http\Modules\IbNasabah\Requests;

use App\Http\Modules\IbNasabah\Rules\PasswordNasabah;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\IbNasabah\Services\VerifikasiAktivasiService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Langkah 2 aktivasi: data pribadi + No. HP (ID login) + password. Hanya untuk nasabah yang sudah
 * lolos POST /nasabah/aktivasi/cek dalam sesi yang sama (atau membawa `aktivasi_token` dari sana)
 * dan belum kedaluwarsa.
 */
class AktivasiRequest extends SimpanProfilRequest
{
    protected ?Nasabah $nasabahAktivasi = null;

    protected ?string $kodeId = null;

    public function authorize(): bool
    {
        $hasil = app(VerifikasiAktivasiService::class)->hasil($this);

        if ($hasil === null) {
            return false;
        }

        $this->kodeId = $hasil['kode_id'];
        $this->nasabahAktivasi = Nasabah::query()->whereKey($hasil['nasabah_id'])->where('is_active', true)->first();

        // Lembaga tidak bisa memakai IB, termasuk bila jenisnya diubah setelah langkah 1.
        if ($this->nasabahAktivasi === null || $this->nasabahAktivasi->isLembaga()) {
            return false;
        }

        // Ditolak lebih awal agar nasabah tidak mengisi ulang formulir sia-sia; penentunya tetap di
        // transaksi aktivasi. Nasabah yang sudah punya akun diteruskan untuk dijawab 409.
        $kode = app(KodeAktivasiService::class);

        return ! $kode->wajib()
            || $kode->masihBerlaku($this->kodeId, $this->nasabahAktivasi->id)
            || $this->nasabahAktivasi->akunIb()->exists();
    }

    protected function failedAuthorization(): void
    {
        $this->tolakVerifikasi();
    }

    /**
     * @throws HttpResponseException 403 VERIFIKASI_DIPERLUKAN: ulangi dari langkah 1
     */
    public function tolakVerifikasi(): never
    {
        app(VerifikasiAktivasiService::class)->lupakanSesi($this);

        throw new HttpResponseException(response()->json([
            'message' => 'Sesi aktivasi tidak ditemukan atau sudah kedaluwarsa. Ulangi verifikasi NISN/No. nasabah dan nomor rekening.',
            'kode' => 'VERIFIKASI_DIPERLUKAN',
        ], 403));
    }

    public function nasabah(): Nasabah
    {
        return $this->nasabahAktivasi;
    }

    /**
     * ID kode aktivasi dari langkah 1; null bila saklar kode mati saat itu.
     */
    public function kodeId(): ?string
    {
        return $this->kodeId;
    }

    protected function prepareForValidation(): void
    {
        $service = app(AkunNasabahService::class);

        $this->merge(collect(['no_hp', 'no_hp_confirmation'])
            ->filter(fn ($field) => is_string($this->input($field)))
            ->mapWithKeys(fn ($field) => [$field => $service->normalisasiHp($this->input($field))])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $terlarang = app(AkunNasabahService::class)->identitasTerlarang($this->nasabahAktivasi, (string) $this->input('no_hp'));

        return [
            ...parent::rules(),
            'no_hp' => ['required', 'string', 'regex:'.self::POLA_HP, 'unique:akun_nasabah,no_hp'],
            'no_hp_confirmation' => ['required', 'same:no_hp'],
            'password' => ['required', 'string', 'max:255', new PasswordNasabah($terlarang)],
            'password_confirmation' => ['required', 'same:password'],
            'persetujuan' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'no_hp.regex' => 'Format No. HP tidak valid.',
            'no_hp.unique' => 'No. HP sudah dipakai akun lain.',
            'no_hp_confirmation.required' => 'Ulangi No. HP wajib diisi.',
            'no_hp_confirmation.same' => 'Konfirmasi No. HP tidak sama.',
            'password_confirmation.required' => 'Konfirmasi password wajib diisi.',
            'password_confirmation.same' => 'Konfirmasi password tidak sama.',
            'persetujuan.accepted' => 'Persetujuan wajib dicentang.',
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'no_hp' => 'No. HP', 'password' => 'password'];
    }

    protected function wajibWali(): bool
    {
        return $this->nasabahAktivasi->jenis === 'siswa';
    }
}
