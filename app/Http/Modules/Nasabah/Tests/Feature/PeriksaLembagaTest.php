<?php

use App\Http\Modules\Autodebet\Models\Autodebet;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Transaksi\Models\Transaksi;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| php artisan lembaga:periksa [--hapus-akun-ib] [--force]
*/

beforeEach(function () {
    $this->travelTo('2026-12-18 09:00:00');
    $tabungan = JenisRekening::kode(JenisRekening::TABUNGAN);
    $wisata = JenisRekening::factory()->create(['kode' => 'wisata', 'nama' => 'Tabungan Wisata', 'prefix' => '41']);
    $rekening = function (Nasabah $nasabah, string $nomor, JenisRekening $jenis, string $saldo, string $status = Rekening::AKTIF) {
        $r = Rekening::factory()->create(['nasabah_id' => $nasabah->id, 'nomor' => $nomor, 'jenis_rekening_id' => $jenis->id, 'saldo_awal' => $saldo, 'status' => $status]);
        $r->forceFill(['saldo' => $saldo])->save();

        return $r;
    };
    $lembaga = fn (string $nomor, string $nama) => Nasabah::factory()->create(['jenis' => 'lembaga', 'nomor' => $nomor, 'nama' => $nama, 'nis' => null, 'nisn' => null, 'kelas' => null, 'jenis_kelamin' => null]);
    $kode = fn (Nasabah $nasabah, $dipakai = null) => KodeAktivasi::query()->forceCreate([
        'nasabah_id' => $nasabah->id, 'kode_hash' => hash('sha256', $nasabah->id), 'berlaku_sampai' => now()->addDays(14), 'dipakai_at' => $dipakai,
    ]);

    // OSIS: data lama yang melanggar semua aturan.
    $this->osis = $lembaga('NSB-000100', 'OSIS SMK');
    $utama = $rekening($this->osis, '000100', $tabungan, '150000.00');
    $tujuan = $rekening($this->osis, '41000100', $wisata, '25000.50');
    $rekening($this->osis, '0001001', $tabungan, '0.00', Rekening::TUTUP);
    $this->akunOsis = AkunNasabah::factory()->create(['nasabah_id' => $this->osis->id, 'no_hp' => '081300000100']);
    $this->akunOsis->createToken('HP 1', ['nasabah'], now()->addDays(30));
    $this->akunOsis->createToken('HP 2', ['nasabah'], now()->addDays(30));
    $kode($this->osis, now());
    Autodebet::query()->create([
        'rekening_id' => $tujuan->id, 'sumber_rekening_id' => $utama->id, 'nominal' => '10000', 'periode' => Autodebet::BULANAN,
        'hari' => 5, 'mulai' => '2026-12-01', 'jatuh_tempo' => '2027-01-05', 'status' => Autodebet::AKTIF,
    ]);

    // Koperasi: sesuai aturan, tetapi masih punya kode aktivasi.
    $this->koperasi = $lembaga('NSB-000200', 'Koperasi Siswa');
    $rekening($this->koperasi, '000200', $tabungan, '500000.00');
    $kode($this->koperasi);

    // Pramuka: sesuai aturan, tidak tercantum di laporan.
    $pramuka = $lembaga('NSB-000300', 'Pramuka');
    $rekening($pramuka, '000300', $tabungan, '1000.00');

    // Siswa dengan akun IB, token, dan kode: tidak pernah disentuh.
    $siswa = Nasabah::factory()->create(['jenis' => 'siswa', 'nomor' => 'NSB-000400', 'nisn' => '0090000400']);
    $rekening($siswa, '0090000400', $tabungan, '70000.00');
    $rekening($siswa, '410090000400', $wisata, '5000.00');
    $this->akunSiswa = AkunNasabah::factory()->create(['nasabah_id' => $siswa->id]);
    $this->akunSiswa->createToken('HP siswa', ['nasabah'], now()->addDays(30));
    $kode($siswa);
});

/**
 * Rekening, saldo, transaksi, dan autodebet: tidak boleh berubah oleh perintah ini.
 */
function dataBank(): string
{
    return json_encode([
        DB::table('rekening')->orderBy('id')->get(),
        DB::table('transaksi')->orderBy('id')->get(),
        DB::table('autodebet')->orderBy('id')->get(),
        DB::table('nasabah')->orderBy('id')->get(),
    ]);
}

function jumlahDataIb(): array
{
    return [AkunNasabah::count(), DB::table('personal_access_tokens')->count(), KodeAktivasi::count()];
}

it('tanpa opsi hanya membuat laporan, tanpa mengubah data', function () {
    $sebelum = dataBank();

    $this->artisan('lembaga:periksa')
        ->expectsOutputToContain('1. Rekening aktif lembaga yang melanggar aturan')
        ->expectsTable(['No. nasabah', 'Nama', 'Rekening', 'Jenis', 'Saldo', 'Masalah'], [
            ['NSB-000100', 'OSIS SMK', '000100', 'Tabungan Pelajar', 'Rp 150.000', 'lebih dari 1 rekening aktif'],
            ['NSB-000100', 'OSIS SMK', '41000100', 'Tabungan Wisata', 'Rp 25.000,50', 'lebih dari 1 rekening aktif; bukan Tabungan Pelajar'],
        ])
        ->expectsOutputToContain('Total: 1 lembaga, 2 rekening, saldo Rp 175.000,50')
        ->expectsTable(['No. nasabah', 'Nama', 'No. HP akun IB', 'Token', 'Kode aktivasi'], [
            ['NSB-000100', 'OSIS SMK', '081300000100', 2, 1],
            ['NSB-000200', 'Koperasi Siswa', '-', 0, 1],
        ])
        ->expectsOutputToContain('Total: 2 lembaga, 1 akun IB, 2 token, 2 kode aktivasi')
        ->expectsTable(['No. nasabah', 'Nama', 'Rekening tujuan', 'Rekening sumber', 'Nominal', 'Jadwal', 'Status'], [
            ['NSB-000100', 'OSIS SMK', '41000100', '000100', 'Rp 10.000', 'Bulanan, Tiap tanggal 5', 'Aktif'],
        ])
        ->expectsOutputToContain('Total: 1 autodebet')
        ->expectsOutputToContain('Hanya laporan; tidak ada data yang diubah.')
        ->assertSuccessful();

    expect(dataBank())->toBe($sebelum)
        ->and(jumlahDataIb())->toBe([2, 3, 3]);
});

it('laporan kosong bila semua lembaga sesuai aturan', function () {
    Nasabah::query()->where('jenis', 'lembaga')->whereKeyNot($this->koperasi->id)->update(['jenis' => 'guru']);
    KodeAktivasi::query()->where('nasabah_id', $this->koperasi->id)->delete();

    $this->artisan('lembaga:periksa')
        ->doesntExpectOutputToContain('Total:')
        ->doesntExpectOutputToContain('Hanya laporan')
        ->assertSuccessful();
});

it('--hapus-akun-ib meminta konfirmasi; bila dibatalkan tidak ada yang dihapus', function () {
    $this->artisan('lembaga:periksa --hapus-akun-ib')
        ->expectsConfirmation('Hapus 1 akun IB, 2 token, dan 2 kode aktivasi milik 2 lembaga? Rekening, saldo, dan transaksi tidak disentuh.', 'no')
        ->expectsOutputToContain('Dibatalkan')
        ->assertFailed();

    expect(jumlahDataIb())->toBe([2, 3, 3]);
});

it('--hapus-akun-ib menghapus akun, token, dan kode lembaga saja, dengan log per akun, tanpa menyentuh data bank', function () {
    $sebelum = dataBank();
    $transaksi = Transaksi::count();

    $this->artisan('lembaga:periksa --hapus-akun-ib')
        ->expectsConfirmation('Hapus 1 akun IB, 2 token, dan 2 kode aktivasi milik 2 lembaga? Rekening, saldo, dan transaksi tidak disentuh.', 'yes')
        ->expectsOutputToContain('Dihapus: 1 akun IB (beserta tokennya) dan 2 kode aktivasi.')
        ->assertSuccessful();

    expect(AkunNasabah::pluck('id')->all())->toBe([$this->akunSiswa->id])
        ->and($this->akunSiswa->tokens()->count())->toBe(1)
        ->and(DB::table('personal_access_tokens')->count())->toBe(1)
        ->and(KodeAktivasi::whereIn('nasabah_id', [$this->osis->id, $this->koperasi->id])->count())->toBe(0)
        ->and(KodeAktivasi::count())->toBe(1)
        ->and(dataBank())->toBe($sebelum)
        ->and(Transaksi::count())->toBe($transaksi);

    $log = Activity::query()->where('event', 'hapus_akun_ib_lembaga')->sole();
    expect($log->subject_id)->toBe($this->osis->id)
        ->and($log->causer_id)->toBeNull()
        ->and($log->properties['no_hp'])->toBe('081300000100');
    expect(Activity::query()->where('event', 'hapus_kode_aktivasi_lembaga')->sole()->subject_id)->toBe($this->koperasi->id);

    // Idempoten: dijalankan lagi tidak mengubah apa pun dan tidak menambah log.
    $this->artisan('lembaga:periksa --hapus-akun-ib --force')
        ->expectsOutputToContain('Tidak ada akun IB, token, atau kode aktivasi lembaga yang perlu dihapus.')
        ->assertSuccessful();

    expect(Activity::query()->whereIn('event', ['hapus_akun_ib_lembaga', 'hapus_kode_aktivasi_lembaga'])->count())->toBe(2)
        ->and(dataBank())->toBe($sebelum)
        ->and(jumlahDataIb())->toBe([1, 1, 1]);
});

it('--force melewati konfirmasi', function () {
    $this->artisan('lembaga:periksa --hapus-akun-ib --force')->assertSuccessful();

    expect(jumlahDataIb())->toBe([1, 1, 1]);
});
