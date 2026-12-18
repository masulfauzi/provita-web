<?php

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Models\User;

/*
| Perubahan jenis nasabah **menjadi** lembaga ditolak bila datanya melanggar aturan lembaga
| (satu rekening aktif Tabungan Pelajar, tanpa akun IB). Dari lembaga ke jenis lain tetap boleh.
*/

beforeEach(function () {
    $this->teller = userWithRole('teller');
    $this->nasabah = Nasabah::factory()->create(['jenis' => 'guru', 'nama' => 'Kas Guru', 'nis' => null, 'nisn' => null]);
    $this->wisata = JenisRekening::factory()->create(['kode' => 'wisata', 'nama' => 'Tabungan Wisata', 'prefix' => '41']);
    $this->ubah = fn (string $jenis, array $data = []) => $this->actingAs($this->teller)->put("/nasabah/{$this->nasabah->id}", [
        'nama' => $this->nasabah->nama,
        'jenis' => $jenis,
        'jenis_kelamin' => $jenis === 'lembaga' ? null : 'L',
        ...$data,
    ]);
});

function rekeningUji(Nasabah $nasabah, string $nomor, ?JenisRekening $jenis = null, string $status = Rekening::AKTIF): Rekening
{
    return Rekening::factory()->create([
        'nasabah_id' => $nasabah->id,
        'nomor' => $nomor,
        'jenis_rekening_id' => ($jenis ?? JenisRekening::kode(JenisRekening::TABUNGAN))->id,
        'status' => $status,
    ]);
}

it('menolak menjadi lembaga bila punya rekening aktif selain Tabungan Pelajar', function () {
    rekeningUji($this->nasabah, '41000001', $this->wisata);

    ($this->ubah)('lembaga')->assertSessionHasErrors([
        'jenis' => 'Tidak bisa diubah menjadi lembaga. Nasabah masih punya rekening aktif 41000001 (Tabungan Wisata). Nasabah lembaga hanya boleh punya rekening Tabungan Pelajar.',
    ]);

    expect($this->nasabah->refresh()->jenis)->toBe('guru');
});

it('menolak menjadi lembaga bila punya lebih dari satu rekening aktif', function () {
    rekeningUji($this->nasabah, '000001');
    rekeningUji($this->nasabah, '0000011');

    ($this->ubah)('lembaga')->assertSessionHasErrors([
        'jenis' => 'Tidak bisa diubah menjadi lembaga. Nasabah punya 2 rekening aktif. Nasabah lembaga hanya boleh punya satu rekening aktif.',
    ]);

    expect($this->nasabah->refresh()->jenis)->toBe('guru');
});

it('menolak menjadi lembaga bila punya akun Internet Banking', function () {
    rekeningUji($this->nasabah, '000001');
    AkunNasabah::factory()->create(['nasabah_id' => $this->nasabah->id]);

    ($this->ubah)('lembaga')->assertSessionHasErrors([
        'jenis' => 'Tidak bisa diubah menjadi lembaga karena nasabah punya akun Internet Banking, yang tidak tersedia untuk lembaga. Reset akun IB-nya terlebih dahulu.',
    ]);

    expect($this->nasabah->refresh()->jenis)->toBe('guru');
});

it('boleh menjadi lembaga dengan satu Tabungan Pelajar aktif (rekening tertutup diabaikan); kode aktivasi hangus', function () {
    rekeningUji($this->nasabah, '000001');
    rekeningUji($this->nasabah, '41000001', $this->wisata, Rekening::TUTUP);
    app(KodeAktivasiService::class)->terbitkan($this->nasabah, User::factory()->create(), false, fn () => '');

    ($this->ubah)('lembaga')->assertSessionHasNoErrors()->assertRedirect("/nasabah/{$this->nasabah->id}");

    expect($this->nasabah->refresh()->jenis)->toBe('lembaga')
        ->and(KodeAktivasi::count())->toBe(0);
});

it('dari lembaga ke jenis lain tetap boleh, dan data lembaga lama tetap bisa disunting', function () {
    // Data lama yang melanggar aturan: perubahan selain jenis tidak terhalang.
    Nasabah::query()->whereKey($this->nasabah->id)->update(['jenis' => 'lembaga']);
    rekeningUji($this->nasabah, '000001');
    rekeningUji($this->nasabah, '41000001', $this->wisata);

    ($this->ubah)('lembaga', ['nama' => 'Kas Guru Baru'])->assertSessionHasNoErrors();
    expect($this->nasabah->refresh()->nama)->toBe('Kas Guru Baru');

    ($this->ubah)('karyawan', ['nama' => 'Kas Guru Baru'])->assertSessionHasNoErrors();
    expect($this->nasabah->refresh()->jenis)->toBe('karyawan');
});
