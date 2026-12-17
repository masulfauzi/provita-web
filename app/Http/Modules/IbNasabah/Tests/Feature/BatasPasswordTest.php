<?php

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Services\BatasPasswordService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\Rekening;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    config(['ib.batas_password.maks_gagal' => 6]);
    $this->nasabah = Nasabah::factory()->create(['nisn' => '0090025039']);
    Rekening::factory()->create(['nasabah_id' => $this->nasabah->id, 'nomor' => '25039']);
    $this->akun = AkunNasabah::factory()->create(['nasabah_id' => $this->nasabah->id, 'no_hp' => '081234567890']);
});

function loginDari(string $ip, string $noHp, string $password = 'salah', bool $token = false)
{
    $klien = denganToken(null);
    $klien = ($token ? $klien : dariIb())->withServerVariables(['REMOTE_ADDR' => $ip]);

    return $klien->postJson('/api/v1/nasabah/'.($token ? 'token' : 'login'), ['no_hp' => $noHp, 'password' => $password, 'device_name' => 'HP']);
}

it('gagal login dibatasi per No. HP dari semua IP, bersama untuk web dan token, terdaftar atau tidak', function (string $noHp) {
    foreach (range(1, 6) as $i) {
        loginDari("10.0.0.{$i}", $noHp, token: $i % 2 === 0)
            ->assertStatus(422)->assertJsonPath('message', 'No. HP atau password salah.')->assertJsonPath('sisa_percobaan', min(4, 6 - $i));
    }

    foreach ([false, true] as $token) {
        $respons = loginDari('10.0.0.99', '+62'.substr($noHp, 1), 'Provita2026', $token)->assertStatus(429);
        expect($respons->json('retry_after'))->toBeGreaterThan(60)->toBeLessThanOrEqual(3600)
            ->and($respons->json('message'))->toStartWith('Terlalu banyak percobaan login. Coba lagi dalam ')
            ->and($respons->headers->get('Retry-After'))->toBe((string) $respons->json('retry_after'));
    }

    $this->travel(60)->minutes();
    loginDari('10.0.0.99', $noHp)->assertStatus(422);
})->with(['terdaftar' => '081234567890', 'tidak terdaftar' => '089999999999']);

it('login berhasil menghapus hitungan; nomor lain tidak ikut terkunci', function () {
    foreach (range(1, 5) as $i) {
        loginDari("10.0.0.{$i}", '081234567890')->assertStatus(422);
    }
    loginDari('10.0.0.6', '081234567890', 'Provita2026')->assertOk();

    foreach (range(1, 6) as $i) {
        loginDari("10.0.1.{$i}", '081234567890')->assertStatus(422);
    }
    loginDari('10.0.1.9', '081234567890')->assertStatus(429);
    loginDari('10.0.1.9', '089999999999')->assertStatus(422);
});

it('login yang terkunci tidak mengganggu token yang sudah ada, dan aktivasi ulang membuka kunci', function () {
    $token = tokenNasabah($this->akun);
    foreach (range(1, 6) as $i) {
        loginDari("10.0.0.{$i}", '081234567890');
    }
    loginDari('10.0.0.9', '081234567890', 'Provita2026', true)->assertStatus(429);

    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();
    denganToken($token)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])->assertOk();

    $aktivasi = denganToken(null)->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => '0090025039', 'no_rekening' => '25039'])->json('data.aktivasi_token');
    denganToken(null)->postJson('/api/v1/nasabah/aktivasi', profilValid([
        'aktivasi_token' => $aktivasi, 'no_hp' => '081234567890', 'no_hp_confirmation' => '081234567890',
        'password' => 'Baru2026ok', 'password_confirmation' => 'Baru2026ok', 'persetujuan' => true,
    ]))->assertCreated();

    loginDari('10.0.0.9', '081234567890', 'Baru2026ok', true)->assertCreated();
});

it('salah password dihitung bersama di ganti password, ganti No. HP, dan hapus akun', function () {
    $token = tokenNasabah($this->akun);
    $kirim = fn (int $i, string $password) => match ($i % 3) {
        0 => denganToken($token)->putJson('/api/v1/nasabah/password', ['password_lama' => $password]),
        1 => denganToken($token)->putJson('/api/v1/nasabah/no-hp', ['password' => $password]),
        2 => denganToken($token)->postJson('/api/v1/nasabah/akun/hapus', ['password' => $password]),
    };

    foreach (range(1, 6) as $i) {
        $kirim($i, 'salah')->assertStatus(422)->assertJsonValidationErrors([$i % 3 === 0 ? 'password_lama' : 'password' => 'Password saat ini salah.']);
    }

    foreach (range(1, 3) as $i) {
        $kirim($i, 'Provita2026')->assertStatus(429)->assertHeader('Retry-After')->assertJsonStructure(['message', 'retry_after']);
    }
    expect(AkunNasabah::count())->toBe(1);

    // Login tidak ikut terkunci.
    loginDari('10.0.0.1', '081234567890', 'Provita2026', true)->assertCreated();
});

it('password bukan string ditolak 422, bukan 500', function () {
    $token = tokenNasabah($this->akun);

    denganToken($token)->putJson('/api/v1/nasabah/password', ['password_lama' => ['x'], 'password' => ['x']])->assertStatus(422);
    denganToken($token)->putJson('/api/v1/nasabah/no-hp', ['password' => ['x']])->assertStatus(422);
});

it('hash diperiksa sekali dengan biaya yang sama untuk No. HP terdaftar, tidak terdaftar, dan nonaktif', function (string $noHp, bool $aktif) {
    $this->akun->update(['is_active' => $aktif]);
    $asli = Hash::getFacadeRoot();
    Hash::shouldReceive('check')->once()->withArgs(function ($password, $hash) {
        $info = password_get_info($hash);

        return strlen($hash) === 60 && $info['algoName'] === 'bcrypt' && $info['options']['cost'] === (int) config('hashing.bcrypt.rounds');
    })->andReturnUsing(fn (...$a) => $asli->check(...$a));

    loginDari('10.0.0.1', $noHp, 'Provita2026', true)->assertStatus(422);
})->with([['089999999999', true], ['081234567890', false]]);

it('hash pembanding tidak pernah dianggap cocok', function () {
    expect(app(BatasPasswordService::class)->cocok('', null))->toBeFalse()
        ->and(app(BatasPasswordService::class)->cocok('Provita2026', null))->toBeFalse();
});
