<?php

namespace App\Http\Modules\Nasabah\Services;

use App\Http\Modules\Autodebet\Models\Autodebet;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use Illuminate\Support\Collection;

/**
 * Data nasabah lembaga yang dibuat sebelum aturan lembaga berlaku (satu rekening aktif Tabungan
 * Pelajar, tanpa Internet Banking). Hanya membaca, kecuali hapusAkunIb().
 */
class LembagaService
{
    /**
     * Rekening aktif milik lembaga yang melanggar aturan: semua rekening aktif lembaga yang punya
     * lebih dari satu rekening aktif atau punya rekening aktif selain Tabungan Pelajar.
     *
     * @return Collection<int, array{nasabah: string, nama: string, rekening: string, jenis: string|null, saldo: string, masalah: string}>
     */
    public function rekeningBermasalah(): Collection
    {
        return Rekening::query()
            ->with(['nasabah:id,nomor,nama', 'jenisRekening:id,kode,nama'])
            ->where('status', Rekening::AKTIF)
            ->whereHas('nasabah', fn ($q) => $q->where('jenis', Nasabah::LEMBAGA))
            ->get(['id', 'nomor', 'nasabah_id', 'jenis_rekening_id', 'saldo'])
            ->groupBy('nasabah_id')
            ->flatMap(function (Collection $rekening) {
                $banyak = $rekening->count() > 1;

                return $rekening->map(function (Rekening $r) use ($banyak) {
                    $bukanPelajar = $r->jenisRekening?->kode !== JenisRekening::TABUNGAN;

                    return [
                        'nasabah' => $r->nasabah->nomor,
                        'nama' => $r->nasabah->nama,
                        'rekening' => $r->nomor,
                        'jenis' => $r->jenisRekening?->nama,
                        'saldo' => $r->saldo,
                        'masalah' => implode('; ', array_filter([
                            $banyak ? 'lebih dari 1 rekening aktif' : null,
                            $bukanPelajar ? 'bukan Tabungan Pelajar' : null,
                        ])),
                    ];
                });
            })
            ->filter(fn (array $baris) => $baris['masalah'] !== '')
            ->sortBy([['nasabah', 'asc'], ['rekening', 'asc']])
            ->values();
    }

    /**
     * Lembaga yang masih punya akun IB, token aplikasi, atau kode aktivasi.
     *
     * @return Collection<int, array{id: string, nasabah: string, nama: string, no_hp: string|null, token: int, kode: int}>
     */
    public function dataIb(): Collection
    {
        if (! class_exists(AkunNasabah::class)) {
            return collect();
        }

        $akun = AkunNasabah::query()
            ->withCount('tokens')
            ->whereHas('nasabah', fn ($q) => $q->where('jenis', Nasabah::LEMBAGA))
            ->get(['id', 'nasabah_id', 'no_hp'])
            ->keyBy('nasabah_id');

        $kode = KodeAktivasi::query()
            ->whereHas('nasabah', fn ($q) => $q->where('jenis', Nasabah::LEMBAGA))
            ->selectRaw('nasabah_id, count(*) as jumlah')
            ->groupBy('nasabah_id')
            ->pluck('jumlah', 'nasabah_id');

        return Nasabah::query()
            ->whereKey($akun->keys()->merge($kode->keys())->unique()->values())
            ->orderBy('nomor')
            ->get(['id', 'nomor', 'nama'])
            ->map(fn (Nasabah $n) => [
                'id' => $n->id,
                'nasabah' => $n->nomor,
                'nama' => $n->nama,
                'no_hp' => $akun->get($n->id)?->no_hp,
                'token' => (int) ($akun->get($n->id)?->tokens_count ?? 0),
                'kode' => (int) ($kode[$n->id] ?? 0),
            ]);
    }

    /**
     * Autodebet (semua status) yang rekening tujuan atau sumbernya milik lembaga.
     *
     * @return Collection<int, array{nasabah: string, nama: string, tujuan: string, sumber: string|null, nominal: string, jadwal: string, status: string}>
     */
    public function autodebet(): Collection
    {
        if (! class_exists(Autodebet::class)) {
            return collect();
        }

        $milikLembaga = fn ($q) => $q->whereHas('nasabah', fn ($n) => $n->where('jenis', Nasabah::LEMBAGA));

        return Autodebet::query()
            ->with(['rekening.nasabah:id,nomor,nama', 'sumber:id,nomor'])
            ->where(fn ($q) => $q->whereHas('rekening', $milikLembaga)->orWhereHas('sumber', $milikLembaga))
            ->get()
            ->map(fn (Autodebet $a) => [
                'nasabah' => $a->rekening->nasabah->nomor,
                'nama' => $a->rekening->nasabah->nama,
                'tujuan' => $a->rekening->nomor,
                'sumber' => $a->sumber?->nomor,
                'nominal' => $a->nominal,
                'jadwal' => Autodebet::PERIODE[$a->periode].', '.$a->jadwalLabel(),
                'status' => Autodebet::STATUS[$a->status] ?? $a->status,
            ])
            ->sortBy([['nasabah', 'asc'], ['tujuan', 'asc']])
            ->values();
    }

    /**
     * Hapus akun IB, token, dan kode aktivasi lembaga yang tercantum. Nasabah yang (sekarang)
     * bukan lembaga dilewati oleh AkunNasabahService::hapusAkunLembaga().
     *
     * @param  iterable<string>  $nasabahId
     * @return array{akun: int, kode: int}
     */
    public function hapusAkunIb(iterable $nasabahId): array
    {
        $hasil = ['akun' => 0, 'kode' => 0];
        $service = app(AkunNasabahService::class);

        foreach (Nasabah::query()->whereKey(collect($nasabahId)->all())->where('jenis', Nasabah::LEMBAGA)->orderBy('nomor')->get() as $nasabah) {
            [$akun, $kode] = $service->hapusAkunLembaga($nasabah);
            $hasil['akun'] += (int) $akun;
            $hasil['kode'] += $kode;
        }

        return $hasil;
    }
}
