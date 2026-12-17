<?php

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Pengaturan\Database\Seeders\PengaturanSeeder;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Transaksi\Services\TransaksiService;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->siswa = Nasabah::factory()->create(['nisn' => '0090025039', 'nama' => 'Ayu Lestari', 'no_hp' => null]);
    $this->rekening = Rekening::factory()->create(['nasabah_id' => $this->siswa->id, 'nomor' => '25039']);
});

function cekMobile(string $identitas = '0090025039', string $rekening = '25039')
{
    return denganToken(null)->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => $identitas, 'no_rekening' => $rekening]);
}

function aktivasiMobile(mixed $token, array $ubah = [])
{
    return denganToken(null)->postJson('/api/v1/nasabah/aktivasi', profilValid([
        'aktivasi_token' => $token,
        'no_hp' => '081311112222',
        'no_hp_confirmation' => '081311112222',
        'password' => 'Ayu2026ok',
        'password_confirmation' => 'Ayu2026ok',
        'persetujuan' => true,
        ...$ubah,
    ]));
}

it('aktivasi sampai mutasi dan PDF tanpa Origin maupun cookie', function () {
    $this->seed(PengaturanSeeder::class);
    app(TransaksiService::class)->setor($this->rekening, 50000);

    $cek = cekMobile()->assertOk()->assertJsonPath('data.nama', 'Ayu Lestari')->assertCookieMissing(config('ib.session.cookie'))->json('data');
    expect(array_keys($cek))->toBe(['nama', 'kelas', 'jenis_nasabah', 'wajib_wali', 'berlaku_sampai', 'aktivasi_token'])
        ->and(strlen($cek['aktivasi_token']))->toBe(64);

    aktivasiMobile($cek['aktivasi_token'])->assertCreated()->assertJsonPath('data.no_hp', '081311112222');

    $token = tokenNasabah(AkunNasabah::sole(), 'Ayu2026ok');

    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk()->assertJsonPath('data.nama', 'Ayu Lestari');
    $id = denganToken($token)->getJson('/api/v1/nasabah/rekening')->assertOk()->assertJsonPath('data.0.saldo', '50000.00')->json('data.0.id');
    denganToken($token)->getJson("/api/v1/nasabah/rekening/{$id}/mutasi")->assertOk()->assertJsonCount(1, 'data');
    denganToken($token)->getJson('/api/v1/nasabah/mutasi/terakhir')->assertOk()->assertJsonPath('data.0.rekening_id', $id);

    $pdf = denganToken($token)->get("/api/v1/nasabah/rekening/{$id}/mutasi.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
});

it('token aktivasi disimpan sebagai hash dan tidak memuat data nasabah', function () {
    $token = cekMobile()->json('data.aktivasi_token');

    expect(Cache::get("ib-aktivasi-token|{$token}"))->toBeNull()
        ->and(Cache::get('ib-aktivasi-token|'.hash('sha256', $token))['nasabah_id'])->toBe($this->siswa->id);
});

it('token kedaluwarsa, diubah, kosong, atau bukan string dijawab VERIFIKASI_DIPERLUKAN', function () {
    $token = cekMobile()->json('data.aktivasi_token');

    foreach ([$token.'x', substr($token, 0, -1), strrev($token), '', null, [$token], $this->siswa->id] as $salah) {
        aktivasiMobile($salah)->assertForbidden()->assertJsonPath('kode', 'VERIFIKASI_DIPERLUKAN');
    }

    $this->travel(16)->minutes();
    aktivasiMobile($token)->assertForbidden()->assertJsonPath('kode', 'VERIFIKASI_DIPERLUKAN');
    expect(AkunNasabah::count())->toBe(0);
});

it('token tetap berlaku setelah validasi gagal, lalu hangus setelah berhasil', function () {
    $token = cekMobile()->json('data.aktivasi_token');

    aktivasiMobile($token, ['kode_pos' => '1'])->assertStatus(422)->assertJsonValidationErrors('kode_pos');
    aktivasiMobile($token)->assertCreated();

    // Akun direset: tanpa sekali pakai, token lama bisa mengaktivasi lagi.
    app(AkunNasabahService::class)->resetAkun($this->siswa, User::factory()->create());
    aktivasiMobile($token)->assertForbidden()->assertJsonPath('kode', 'VERIFIKASI_DIPERLUKAN');
});

it('nasabah yang sudah punya akun dijawab 409 di kedua langkah', function () {
    $token = cekMobile()->json('data.aktivasi_token');
    AkunNasabah::factory()->create(['nasabah_id' => $this->siswa->id]);

    aktivasiMobile($token)->assertStatus(409)->assertJsonPath('kode', 'SUDAH_AKTIVASI');
    cekMobile()->assertStatus(409)->assertJsonPath('kode', 'SUDAH_AKTIVASI')->assertJsonMissingPath('data');
});

it('nasabah yang dinonaktifkan setelah cek tidak bisa aktivasi', function () {
    $token = cekMobile()->json('data.aktivasi_token');
    $this->siswa->update(['is_active' => false]);

    aktivasiMobile($token)->assertForbidden();
});

it('batas gagal cek dihitung bersama untuk web dan mobile', function () {
    foreach ([4, 3, 2] as $sisa) {
        cekMobile(rekening: '999')->assertStatus(422)->assertJsonPath('sisa_percobaan', $sisa);
    }

    foreach ([1, 0] as $sisa) {
        dariIb()->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => '0090025039', 'no_rekening' => '999'])->assertJsonPath('sisa_percobaan', $sisa);
    }

    cekMobile()->assertStatus(429)->assertHeader('Retry-After');
});

it('sesi web tidak menerima aktivasi_token dan tidak pernah mendapatkannya', function () {
    $token = cekMobile()->json('data.aktivasi_token');

    dariIb()->postJson('/api/v1/nasabah/aktivasi', profilValid(['aktivasi_token' => $token]))
        ->assertForbidden()->assertJsonPath('kode', 'VERIFIKASI_DIPERLUKAN');

    dariIb()->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => '0090025039', 'no_rekening' => '25039'])
        ->assertOk()->assertJsonMissingPath('data.aktivasi_token');
});
