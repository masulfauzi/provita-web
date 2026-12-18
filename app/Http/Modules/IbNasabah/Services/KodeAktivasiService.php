<?php

namespace App\Http\Modules\IbNasabah\Services;

use App\Http\Modules\IbNasabah\Exceptions\KodeAktivasiTidakBerlaku;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Kode aktivasi Internet Banking yang diterbitkan petugas. Kode asli hanya ada di memori selama
 * request penerbitan; database menyimpan HMAC-nya. Satu nasabah satu kode: kode baru menggantikan
 * yang lama.
 */
class KodeAktivasiService
{
    /** Tanpa huruf/angka yang mirip (I, L, O, 0, 1). */
    public const ALFABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const PANJANG = 8;

    /**
     * Saklar IB_KODE_AKTIVASI_WAJIB.
     */
    public function wajib(): bool
    {
        return (bool) config('ib.kode_aktivasi.wajib');
    }

    /**
     * Bentuk baku: huruf besar tanpa spasi dan tanda hubung. Selain string dianggap kosong.
     */
    public function normalisasi(#[SensitiveParameter] mixed $kode): string
    {
        return is_string($kode) ? mb_strtoupper((string) preg_replace('/[\s\p{Pd}]+/u', '', $kode)) : '';
    }

    /**
     * Kode nasabah yang cocok dan masih berlaku, atau null untuk semua penyebab lain.
     */
    public function cocok(Nasabah $nasabah, #[SensitiveParameter] string $kode): ?KodeAktivasi
    {
        $baris = KodeAktivasi::query()->where('nasabah_id', $nasabah->id)->first();

        if (! $baris?->masihBerlaku()) {
            return null;
        }

        $kode = $this->normalisasi($kode);

        // Termasuk APP_PREVIOUS_KEYS, agar kode yang sudah dibagikan tetap berlaku setelah rotasi kunci.
        foreach (app('encrypter')->getAllKeys() as $kunci) {
            if (hash_equals($baris->kode_hash, $this->hash($nasabah->id, $kode, $kunci))) {
                return $baris;
            }
        }

        return null;
    }

    public function masihBerlaku(?string $kodeId, string $nasabahId): bool
    {
        return $kodeId !== null
            && KodeAktivasi::query()->whereKey($kodeId)->where('nasabah_id', $nasabahId)->berlaku()->exists();
    }

    /**
     * Habiskan kode saat aktivasi berhasil. Dipanggil di dalam transaksi aktivasi, setelah baris
     * nasabah dikunci.
     *
     * @throws KodeAktivasiTidakBerlaku
     */
    public function pakai(?string $kodeId, string $nasabahId): void
    {
        $baris = KodeAktivasi::query()->whereKey($kodeId ?? '')->where('nasabah_id', $nasabahId)->lockForUpdate()->first();

        if (! $baris?->masihBerlaku()) {
            throw new KodeAktivasiTidakBerlaku;
        }

        $baris->update(['dipakai_at' => now()]);
    }

    /**
     * Hapus kode yang belum dipakai, supaya sisa kode tidak bisa dipakai setelah akun dibuat tanpa
     * kode (saklar mati), direset, atau dihapus.
     */
    public function hanguskan(string $nasabahId): void
    {
        KodeAktivasi::query()->where('nasabah_id', $nasabahId)->whereNull('dipakai_at')->delete();
    }

    /**
     * Hapus semua kode nasabah, termasuk yang sudah dipakai (pembersihan data lembaga).
     *
     * @return int jumlah baris yang dihapus
     */
    public function hapusSemua(string $nasabahId): int
    {
        return KodeAktivasi::query()->where('nasabah_id', $nasabahId)->delete();
    }

    /**
     * Terbitkan satu kode. Kode lama yang masih berlaku hanya diganti bila `$ganti`.
     *
     * @param  Closure(Collection<int, array<string, mixed>>): string  $buatPdf
     * @return array{slip: array<string, mixed>, pdf: string}
     *
     * @throws ValidationException
     */
    public function terbitkan(Nasabah $nasabah, User $petugas, bool $ganti, Closure $buatPdf): array
    {
        [$slip, $pdf] = $this->simpan(collect([$nasabah]), $petugas, $ganti, $buatPdf);

        activity('nasabah')->performedOn($nasabah)->causedBy($petugas)->event('terbitkan_kode_aktivasi')
            ->withProperties(['nasabah' => $nasabah->nomor, 'berlaku_sampai' => $slip->first()['berlaku_sampai']->toIso8601String()])
            ->log('Kode aktivasi Internet Banking diterbitkan');

        return ['slip' => $slip->first(), 'pdf' => $pdf];
    }

    /**
     * Terbitkan kode untuk semua siswa aktif tanpa akun IB di kelas yang dipilih.
     *
     * @param  list<string>  $kelas
     * @param  bool  $ganti  false = lewati yang masih punya kode berlaku
     * @param  Closure(Collection<int, array<string, mixed>>): string  $buatPdf
     * @return array{jumlah: int, pdf: string}
     *
     * @throws ValidationException
     */
    public function terbitkanMassal(array $kelas, User $petugas, bool $ganti, Closure $buatPdf): array
    {
        $nasabah = $this->calonMassal()
            ->whereIn('kelas', $kelas)
            ->when(! $ganti, fn ($q) => $q->whereNotIn('id', KodeAktivasi::query()->berlaku()->select('nasabah_id')))
            ->orderBy('kelas')->orderBy('nama')->orderBy('id')
            ->get();

        $maks = (int) config('ib.kode_aktivasi.maks_massal');

        if ($nasabah->isEmpty()) {
            throw ValidationException::withMessages(['kelas' => 'Tidak ada siswa yang perlu kode di kelas yang dipilih.']);
        }

        if ($nasabah->count() > $maks) {
            throw ValidationException::withMessages(['kelas' => "Maksimal {$maks} kode sekali terbit (dipilih {$nasabah->count()}). Kurangi kelasnya."]);
        }

        [$slip, $pdf] = $this->simpan($nasabah, $petugas, $ganti, $buatPdf);

        activity('nasabah')->causedBy($petugas)->event('terbitkan_kode_aktivasi_massal')
            ->withProperties([
                'kelas' => $kelas,
                'jumlah' => $slip->count(),
                'ganti_yang_berlaku' => $ganti,
                'berlaku_sampai' => $slip->first()['berlaku_sampai']->toIso8601String(),
                'nasabah' => $nasabah->pluck('nomor')->all(),
            ])
            ->log("Kode aktivasi Internet Banking diterbitkan untuk {$slip->count()} siswa");

        return ['jumlah' => $slip->count(), 'pdf' => $pdf];
    }

    /**
     * Jumlah siswa per kelas untuk halaman penerbitan massal.
     *
     * @return list<array{kelas: string, belum_aktivasi: int, kode_berlaku: int}>
     */
    public function ringkasanKelas(): array
    {
        $hitung = fn (Builder $query) => $query->selectRaw('kelas, count(*) as jumlah')->groupBy('kelas')->orderBy('kelas')->pluck('jumlah', 'kelas');
        $berlaku = $hitung($this->calonMassal()->whereIn('id', KodeAktivasi::query()->berlaku()->select('nasabah_id')));

        return $hitung($this->calonMassal())
            ->map(fn ($jumlah, $kelas) => [
                'kelas' => (string) $kelas,
                'belum_aktivasi' => (int) $jumlah,
                'kode_berlaku' => (int) ($berlaku[$kelas] ?? 0),
            ])
            ->values()->all();
    }

    /**
     * Status kode untuk panel, tanpa kodenya.
     *
     * @return array{status: string, berlaku_sampai?: string, dipakai_at?: string|null, diterbitkan_at?: string|null, petugas?: string|null}
     */
    public function status(Nasabah $nasabah): array
    {
        $baris = KodeAktivasi::query()->with('penerbit:id,name')->where('nasabah_id', $nasabah->id)->first();

        if (! $baris) {
            return ['status' => 'belum'];
        }

        return [
            'status' => match (true) {
                $baris->dipakai_at !== null => 'dipakai',
                $baris->masihBerlaku() => 'berlaku',
                default => 'kedaluwarsa',
            },
            'berlaku_sampai' => $baris->berlaku_sampai->toIso8601String(),
            'dipakai_at' => $baris->dipakai_at?->toIso8601String(),
            'diterbitkan_at' => $baris->created_at?->toIso8601String(),
            'petugas' => $baris->penerbit?->name,
        ];
    }

    /**
     * @return Builder<Nasabah>
     */
    protected function calonMassal(): Builder
    {
        return Nasabah::query()->where('jenis', 'siswa')->where('is_active', true)
            ->whereNotNull('kelas')->where('kelas', '!=', '')->whereDoesntHave('akunIb');
    }

    /**
     * Buat kode, render PDF, baru simpan: bila render gagal, kode lama tetap berlaku. Syarat
     * diperiksa ulang setelah baris nasabah dikunci.
     *
     * @param  Collection<int, Nasabah>  $nasabah
     * @return array{0: Collection<int, array<string, mixed>>, 1: string}
     *
     * @throws ValidationException
     */
    protected function simpan(Collection $nasabah, User $petugas, bool $ganti, Closure $buatPdf): array
    {
        $this->pastikanBoleh($nasabah, $ganti);

        // Sampai akhir hari, agar tanggal di slip berlaku penuh.
        $berlakuSampai = now()->addDays(max(1, (int) config('ib.kode_aktivasi.hari_berlaku')))->endOfDay()->startOfSecond();
        $slip = $nasabah->map(fn (Nasabah $n) => $this->slip($n, $berlakuSampai))->values();
        $pdf = $buatPdf($slip);
        $kunci = app('encrypter')->getKey();

        DB::transaction(function () use ($nasabah, $petugas, $ganti, $berlakuSampai, $slip, $kunci) {
            $id = $nasabah->pluck('id');
            $this->pastikanBoleh(Nasabah::query()->whereKey($id)->orderBy('id')->lockForUpdate()->get(), $ganti, $id->count());

            KodeAktivasi::query()->whereIn('nasabah_id', $id)->delete();

            $slip->map(fn (array $s) => [
                'id' => (new KodeAktivasi)->newUniqueId(),
                'nasabah_id' => $s['nasabah_id'],
                'kode_hash' => $this->hash($s['nasabah_id'], $this->normalisasi($s['kode']), $kunci),
                'berlaku_sampai' => $berlakuSampai,
                'diterbitkan_oleh' => $petugas->id,
                'created_at' => now(),
                'updated_at' => now(),
            ])->chunk(200)->each(fn ($baris) => KodeAktivasi::query()->insert($baris->values()->all()));
        });

        return [$slip, $pdf];
    }

    /**
     * @param  Collection<int, Nasabah>  $nasabah
     *
     * @throws ValidationException
     */
    protected function pastikanBoleh(Collection $nasabah, bool $ganti, ?int $jumlah = null): void
    {
        $id = $nasabah->pluck('id');

        $pesan = match (true) {
            $jumlah !== null && $nasabah->count() !== $jumlah,
            $nasabah->contains(fn (Nasabah $n) => ! $n->is_active) => 'Kode aktivasi hanya untuk nasabah aktif. Muat ulang halaman.',
            $nasabah->contains(fn (Nasabah $n) => $n->isLembaga()) => 'Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga, jadi kode aktivasi tidak bisa diterbitkan.',
            Nasabah::query()->whereKey($id)->whereHas('akunIb')->exists() => 'Nasabah sudah mengaktivasi Internet Banking. Muat ulang halaman.',
            ! $ganti && KodeAktivasi::query()->whereIn('nasabah_id', $id)->berlaku()->exists() => 'Masih ada kode yang berlaku. Konfirmasi dulu untuk menggantinya.',
            default => null,
        };

        if ($pesan) {
            throw ValidationException::withMessages(['kode' => $pesan]);
        }
    }

    /**
     * @return array{nasabah_id: string, nama: string, kelas: string|null, label_identitas: string, identitas: string, kode: string, berlaku_sampai: Carbon}
     */
    protected function slip(Nasabah $nasabah, Carbon $berlakuSampai): array
    {
        $pakaiNisn = $nasabah->jenis === 'siswa' && filled($nasabah->nisn);

        return [
            'nasabah_id' => $nasabah->id,
            'nama' => $nasabah->nama,
            'kelas' => $nasabah->kelas,
            'label_identitas' => $pakaiNisn ? 'NISN' : 'No. nasabah',
            'identitas' => $pakaiNisn ? $nasabah->nisn : $nasabah->nomor,
            'kode' => $this->acak(),
            'berlaku_sampai' => $berlakuSampai,
        ];
    }

    /**
     * Kode acak bentuk tampilan XXXX-XXXX.
     */
    protected function acak(): string
    {
        $kode = '';

        for ($i = 0; $i < self::PANJANG; $i++) {
            $kode .= self::ALFABET[random_int(0, strlen(self::ALFABET) - 1)];
        }

        return implode('-', str_split($kode, 4));
    }

    /**
     * ID nasabah ikut di-hash, sehingga hash milik nasabah lain tidak bisa dipakai.
     */
    protected function hash(string $nasabahId, #[SensitiveParameter] string $kode, #[SensitiveParameter] string $kunci): string
    {
        return hash_hmac('sha256', "kode-aktivasi|{$nasabahId}|{$kode}", $kunci);
    }
}
