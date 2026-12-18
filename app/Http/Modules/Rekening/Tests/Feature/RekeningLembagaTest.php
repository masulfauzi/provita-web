<?php

use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Pengaturan\Database\Seeders\PengaturanSeeder;
use App\Http\Modules\Pengaturan\Services\PengaturanService;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Rekening\Services\RekeningService;
use App\Http\Modules\Transaksi\Models\Transaksi;
use App\Http\Modules\Transaksi\Services\TransaksiService;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Nasabah lembaga hanya boleh punya satu rekening aktif, jenis Tabungan Pelajar (kode `tabungan`).
| Setelah rekening itu ditutup, lembaga boleh membuka lagi. Uji bersamaan (row lock) ada di
| tests/Feature/BukaRekeningLembagaBersamaanTest.php (grup mysql).
*/

beforeEach(function () {
    $this->seed(PengaturanSeeder::class);
    app(PengaturanService::class)->setMany(['setoran_awal_minimal' => 10000, 'adm_penutupan' => 0]);
    $this->teller = userWithRole('teller');
    bukaSesiKas();
    $this->osis = Nasabah::factory()->create(['jenis' => 'lembaga', 'nomor' => 'NSB-000123', 'nama' => 'OSIS SMK', 'nisn' => null, 'nis' => null, 'jenis_kelamin' => null]);
    $this->tabungan = JenisRekening::kode(JenisRekening::TABUNGAN);
    $this->wisata = JenisRekening::factory()->create(['kode' => 'wisata', 'nama' => 'Tabungan Wisata', 'prefix' => '41']);
    $this->buka = fn (array $data = []) => $this->actingAs($this->teller)->post('/rekening', [
        'nasabah_id' => $this->osis->id,
        'jenis_rekening_id' => $this->tabungan->id,
        'setoran_awal' => 50000,
        ...$data,
    ]);
});

it('lembaga hanya bisa membuka Tabungan Pelajar', function () {
    ($this->buka)(['jenis_rekening_id' => $this->wisata->id])
        ->assertSessionHasErrors(['jenis_rekening_id' => 'Nasabah lembaga hanya bisa membuka rekening Tabungan Pelajar.']);

    expect(Rekening::count())->toBe(0)->and(Transaksi::count())->toBe(0);

    ($this->buka)()->assertSessionHasNoErrors()->assertRedirect();

    expect($this->osis->rekening()->sole())->nomor->toBe('000123')->saldo->toBe('50000.00');
});

it('lembaga tidak bisa membuka rekening kedua selama yang pertama masih aktif', function () {
    ($this->buka)()->assertSessionHasNoErrors();

    ($this->buka)()->assertSessionHasErrors([
        'nasabah_id' => 'OSIS SMK sudah punya rekening aktif 000123. Nasabah lembaga hanya boleh punya satu rekening aktif; tutup dulu rekening tersebut untuk membuka yang baru.',
    ]);
    ($this->buka)(['jenis_rekening_id' => $this->wisata->id])->assertSessionHasErrors('jenis_rekening_id');

    expect(Rekening::count())->toBe(1)->and(Transaksi::count())->toBe(1);
});

it('setelah rekening lembaga ditutup, lembaga boleh membuka rekening baru', function () {
    ($this->buka)()->assertSessionHasNoErrors();
    app(TransaksiService::class)->tutup($this->osis->rekening()->sole(), $this->teller);

    ($this->buka)(['setoran_awal' => 20000])->assertSessionHasNoErrors()->assertRedirect();

    expect($this->osis->rekening()->orderBy('nomor')->get(['nomor', 'status', 'saldo'])->toArray())->toBe([
        ['nomor' => '000123', 'status' => 'tutup', 'saldo' => '0.00'],
        ['nomor' => '0001231', 'status' => 'aktif', 'saldo' => '20000.00'],
    ]);

    ($this->buka)()->assertSessionHasErrors('nasabah_id');
});

it('aturan berlaku di service, bukan hanya di form', function () {
    $service = app(RekeningService::class);

    expect(fn () => $service->buka($this->osis, $this->wisata, 50000))->toThrow(ValidationException::class);

    $service->buka($this->osis, $this->tabungan, 50000);

    expect(fn () => $service->buka($this->osis, $this->tabungan, 50000))
        ->toThrow(ValidationException::class, 'sudah punya rekening aktif 000123');

    expect(Rekening::count())->toBe(1);
});

it('nasabah selain lembaga tetap bebas membuka beberapa rekening', function () {
    $siswa = Nasabah::factory()->create(['jenis' => 'siswa', 'nisn' => '0012345678']);

    ($this->buka)(['nasabah_id' => $siswa->id])->assertSessionHasNoErrors();
    ($this->buka)(['nasabah_id' => $siswa->id])->assertSessionHasNoErrors();
    ($this->buka)(['nasabah_id' => $siswa->id, 'jenis_rekening_id' => $this->wisata->id])->assertSessionHasNoErrors();

    expect($siswa->rekening()->count())->toBe(3);
});

it('halaman buka rekening dan pencarian nasabah membawa data aturan lembaga', function () {
    $this->actingAs($this->teller)->get("/rekening/create?nasabah={$this->osis->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Rekening::Create')
            ->where('jenisLembaga', $this->tabungan->id)
            ->where('nasabah.jenis', 'lembaga')
            ->where('nasabah.rekening_aktif', 0));

    ($this->buka)();

    $this->actingAs($this->teller)->get("/rekening/create?nasabah={$this->osis->id}")
        ->assertInertia(fn (Assert $page) => $page->where('nasabah.rekening_aktif', 1));

    $this->actingAs($this->teller)->getJson('/nasabah/cari?q=OSIS')
        ->assertOk()
        ->assertJsonPath('0.jenis', 'lembaga')
        ->assertJsonPath('0.rekening_aktif', 1);
});
