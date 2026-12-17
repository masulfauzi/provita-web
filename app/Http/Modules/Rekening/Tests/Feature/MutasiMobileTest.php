<?php

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Pengaturan\Database\Seeders\PengaturanSeeder;
use App\Http\Modules\Pengaturan\Services\PengaturanService;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Transaksi\Services\TransaksiService;
use App\Models\User;

beforeEach(function () {
    $this->seed(PengaturanSeeder::class);
    $this->travelTo('2026-11-11 10:00:00');

    $this->nasabah = Nasabah::factory()->create();
    $this->akun = AkunNasabah::factory()->create(['nasabah_id' => $this->nasabah->id]);
    $this->utama = Rekening::factory()->create(['nasabah_id' => $this->nasabah->id, 'tanggal_buka' => '2026-01-01']);
    $wisata = JenisRekening::factory()->create(['kode' => 'wisata', 'nama' => 'Tabungan Wisata']);
    $this->wisata = Rekening::factory()->create(['nasabah_id' => $this->nasabah->id, 'jenis_rekening_id' => $wisata->id, 'tanggal_buka' => '2026-02-01']);
    $this->milikLain = Rekening::factory()->create();

    $this->token = tokenNasabah($this->akun);
});

function catatMutasi(Rekening $rekening, string $tanggal, string $jenis, int $nominal, ?string $keterangan = null)
{
    app(PengaturanService::class)->set('tanggal_transaksi', $tanggal);

    return app(TransaksiService::class)->{$jenis}($rekening, $nominal, null, $keterangan);
}

it('menandai rekening utama', function () {
    denganToken($this->token)->getJson('/api/v1/nasabah/rekening')
        ->assertJsonPath('data.0.id', $this->utama->id)->assertJsonPath('data.0.utama', true)
        ->assertJsonPath('data.1.id', $this->wisata->id)->assertJsonPath('data.1.utama', false);
});

it('transaksi terakhir lintas rekening milik sendiri, terbaru dulu', function () {
    $a = catatMutasi($this->utama, '2026-11-01', 'setor', 50000);
    $b = catatMutasi($this->wisata, '2026-11-03', 'setor', 20000);
    $c = catatMutasi($this->utama, '2026-11-05', 'tarik', 10000);
    catatMutasi($this->milikLain, '2026-11-10', 'setor', 999000);

    $data = denganToken($this->token)->getJson('/api/v1/nasabah/mutasi/terakhir')->assertOk()->json('data');

    expect(array_column($data, 'id'))->toBe([$c->id, $b->id, $a->id])
        ->and(array_column($data, 'rekening_id'))->toBe([$this->utama->id, $this->wisata->id, $this->utama->id])
        ->and($data[0]['nominal'])->toBe('10000.00')
        ->and($data[0]['jenis'])->toBe('keluar');

    denganToken(User::factory()->create()->createToken('panel')->plainTextToken)->getJson('/api/v1/nasabah/mutasi/terakhir')->assertUnauthorized();

    // Sama lewat sesi web.
    denganToken(null);
    sebagaiNasabah($this->akun)->getJson('/api/v1/nasabah/mutasi/terakhir?limit=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $c->id);
});

it('limit default 5, maksimal 20', function () {
    foreach (range(1, 7) as $i) {
        catatMutasi($this->utama, '2026-11-01', 'setor', 1000 * $i);
    }

    $data = denganToken($this->token)->getJson('/api/v1/nasabah/mutasi/terakhir')->assertJsonCount(5, 'data')->json('data');
    expect($data[0]['nominal'])->toBe('7000.00');

    denganToken($this->token)->getJson('/api/v1/nasabah/mutasi/terakhir?limit=20')->assertJsonCount(7, 'data');

    foreach (['0', '21', 'abc'] as $limit) {
        denganToken($this->token)->getJson("/api/v1/nasabah/mutasi/terakhir?limit={$limit}")->assertStatus(422)->assertJsonValidationErrors('limit');
    }
});

it('menyaring mutasi menurut kategori dan pencarian tanpa mengubah ringkasan', function () {
    catatMutasi($this->utama, '2026-11-01', 'setor', 50000, 'Uang saku 100% dari ayah');
    catatMutasi($this->utama, '2026-11-02', 'setor', 20000, 'Uang saku 1000');
    $tarik = catatMutasi($this->utama, '2026-11-03', 'tarik', 5000); // keterangan kosong → tampil "Penarikan tunai"

    $cari = function (array $query) {
        $respons = denganToken($this->token)->getJson("/api/v1/nasabah/rekening/{$this->utama->id}/mutasi?".http_build_query($query))
            ->assertOk()
            ->assertJsonPath('ringkasan.total_masuk', '70000.00')
            ->assertJsonPath('ringkasan.total_keluar', '5000.00');

        expect($respons->json('meta.total'))->toBe(count($respons->json('data')));

        return array_column($respons->json('data'), 'nominal');
    };

    expect($cari(['kategori' => 'setoran_tunai']))->toBe(['20000.00', '50000.00'])
        ->and($cari(['kategori' => 'penarikan_tunai']))->toBe(['5000.00'])
        ->and($cari(['kategori' => 'bunga']))->toBe([])
        ->and($cari(['q' => 'uang SAKU']))->toBe(['20000.00', '50000.00'])
        ->and($cari(['q' => '100%']))->toBe(['50000.00'])
        ->and($cari(['q' => '%']))->toBe(['50000.00'])
        ->and($cari(['q' => '_']))->toBe([])
        ->and($cari(['q' => '!']))->toBe([])
        ->and($cari(['q' => "' OR 1=1 --"]))->toBe([])
        ->and($cari(['q' => 'penarikan']))->toBe(['5000.00'])
        ->and($cari(['q' => strtoupper(substr($tarik->id, 0, 8)), 'jenis' => 'keluar']))->toBe(['5000.00'])
        ->and($cari(['q' => 'saku', 'kategori' => 'penarikan_tunai']))->toBe([]);
});

it('memvalidasi saringan mutasi', function () {
    foreach (['kategori' => 'qris', 'q' => str_repeat('a', 101)] as $field => $nilai) {
        denganToken($this->token)->getJson("/api/v1/nasabah/rekening/{$this->utama->id}/mutasi?{$field}={$nilai}")
            ->assertStatus(422)->assertJsonValidationErrors($field);
    }
});

it('rekening orang lain dijawab 404 lewat token', function () {
    foreach (['', '/mutasi', '/mutasi.pdf'] as $akhiran) {
        denganToken($this->token)->getJson("/api/v1/nasabah/rekening/{$this->milikLain->id}{$akhiran}")->assertNotFound();
    }
});
