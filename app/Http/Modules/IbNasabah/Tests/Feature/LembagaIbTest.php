<?php

use App\Http\Modules\IbNasabah\Controllers\AktivasiNasabahController;
use App\Http\Modules\IbNasabah\Controllers\AuthNasabahController;
use App\Http\Modules\IbNasabah\Exceptions\AktivasiTidakTersedia;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga, termasuk akun, sesi,
| token, dan kode aktivasi yang sudah ada sebelum aturan ini.
*/

beforeEach(function () {
    $this->travelTo('2026-12-18 09:00:00');
    $this->lembaga = Nasabah::factory()->create(['jenis' => 'lembaga', 'nomor' => 'NSB-000321', 'nama' => 'OSIS SMK', 'nis' => null, 'nisn' => null, 'kelas' => null, 'jenis_kelamin' => null]);
    Rekening::factory()->create(['nasabah_id' => $this->lembaga->id, 'nomor' => '000321']);
});

function cekLembaga(string $identitas, string $rekening, ?string $kode = null, string $ip = '127.0.0.1')
{
    return dariIb()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/nasabah/aktivasi/cek', array_filter([
        'identitas' => $identitas, 'no_rekening' => $rekening, 'kode_aktivasi' => $kode,
    ], fn ($v) => $v !== null));
}

/**
 * Data lama: akun/kode dibuat saat nasabah belum lembaga, lalu jenisnya diubah langsung di
 * database (seperti data yang sudah ada sebelum aturan lembaga).
 */
function jadikanLembagaLangsung(Nasabah $nasabah): void
{
    Nasabah::query()->whereKey($nasabah->id)->update(['jenis' => Nasabah::LEMBAGA]);
}

it('cek aktivasi lembaga yang cocok dijawab 422 pesan lembaga, tanpa verifikasi', function () {
    cekLembaga('000321', '000321')
        ->assertStatus(422)
        ->assertExactJson([
            'message' => AktivasiNasabahController::PESAN_LEMBAGA,
            'errors' => ['identitas' => [AktivasiNasabahController::PESAN_LEMBAGA]],
        ]);

    expect(AktivasiNasabahController::PESAN_LEMBAGA)
        ->toBe('Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga. Hubungi teller Bank Mini.')
        ->and(session()->has(AktivasiNasabahController::KUNCI_SESI))->toBeFalse();

    // Tanpa sesi (aplikasi mobile): tidak ada aktivasi_token.
    denganToken(null)->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => 'NSB-000321', 'no_rekening' => '000321'])
        ->assertStatus(422)
        ->assertJsonPath('errors.identitas.0', AktivasiNasabahController::PESAN_LEMBAGA)
        ->assertJsonMissingPath('data');
});

it('pesan lembaga hanya muncul setelah identitas dan rekening cocok', function () {
    $lain = Nasabah::factory()->create();
    Rekening::factory()->create(['nasabah_id' => $lain->id, 'nomor' => '7777777777']);
    Rekening::factory()->create(['nasabah_id' => $this->lembaga->id, 'nomor' => '0003211', 'status' => Rekening::TUTUP]);

    foreach ([['000321', '7777777777'], ['000321', '0003211'], ['000999', '000321'], ['000321', '1']] as [$identitas, $rekening]) {
        $respons = cekLembaga($identitas, $rekening)->assertStatus(422);

        expect($respons->json('message'))->toBe(AktivasiNasabahController::PESAN_GAGAL)
            ->and($respons->json())->toHaveKey('sisa_percobaan');
    }
});

it('saklar kode menyala: pesan lembaga hanya bila kode lama juga cocok, dan kodenya tetap tidak bisa dipakai', function () {
    config(['ib.kode_aktivasi.wajib' => true]);
    $gagal = 'Data aktivasi tidak cocok. Periksa NISN/No. nasabah, nomor rekening, dan kode aktivasi.';

    // Kode lama: diterbitkan saat nasabah ini belum lembaga.
    Nasabah::query()->whereKey($this->lembaga->id)->update(['jenis' => 'guru']);
    $kode = app(KodeAktivasiService::class)->terbitkan($this->lembaga->refresh(), User::factory()->create(), false, fn () => '')['slip']['kode'];
    jadikanLembagaLangsung($this->lembaga);

    cekLembaga('000321', '000321')->assertStatus(422)->assertJsonPath('errors.kode_aktivasi.0', AktivasiNasabahController::PESAN_KODE_KOSONG);
    cekLembaga('000321', '000321', 'AAAA-AAAA')->assertStatus(422)->assertJsonPath('message', $gagal);
    cekLembaga('000321', '7777777777', $kode)->assertStatus(422)->assertJsonPath('message', $gagal);
    cekLembaga('000321', '000321', $kode)->assertStatus(422)->assertJsonPath('message', AktivasiNasabahController::PESAN_LEMBAGA);

    expect(KodeAktivasi::sole()->dipakai_at)->toBeNull()
        ->and(AkunNasabah::count())->toBe(0);
});

it('cek yang cocok untuk lembaga tidak mengurangi jatah percobaan, sama dengan cek berhasil', function () {
    foreach (range(1, 8) as $_) {
        cekLembaga('000321', '000321')->assertStatus(422)->assertJsonPath('message', AktivasiNasabahController::PESAN_LEMBAGA);
    }

    foreach (range(1, 5) as $i) {
        cekLembaga('000321', '999999999'.$i)->assertStatus(422)->assertJsonPath('sisa_percobaan', 5 - $i);
    }

    cekLembaga('000321', '000321')->assertStatus(429);
});

it('lembaga yang masih punya akun lama juga dijawab pesan lembaga, bukan 409', function () {
    AkunNasabah::factory()->create(['nasabah_id' => $this->lembaga->id]);

    cekLembaga('000321', '000321')->assertStatus(422)->assertJsonPath('message', AktivasiNasabahController::PESAN_LEMBAGA);
});

it('langkah 2 ditolak 403 bila nasabah menjadi lembaga setelah langkah 1', function () {
    $guru = Nasabah::factory()->create(['jenis' => 'guru', 'nomor' => 'NSB-000400', 'nis' => null, 'nisn' => null, 'kelas' => null]);
    Rekening::factory()->create(['nasabah_id' => $guru->id, 'nomor' => '000400']);

    cekLembaga('000400', '000400')->assertOk();
    jadikanLembagaLangsung($guru);

    dariIb()->postJson('/api/v1/nasabah/aktivasi', profilValid([
        'no_hp' => '081311112222', 'no_hp_confirmation' => '081311112222',
        'password' => 'Guru2026ok', 'password_confirmation' => 'Guru2026ok', 'persetujuan' => true,
        'wali_nama' => null, 'wali_hubungan' => null, 'wali_hp' => null,
    ]))->assertForbidden()->assertJsonPath('kode', 'VERIFIKASI_DIPERLUKAN');

    expect(AkunNasabah::count())->toBe(0)
        ->and(session()->has(AktivasiNasabahController::KUNCI_SESI))->toBeFalse();
});

it('transaksi aktivasi menolak lembaga setelah baris nasabah dikunci', function () {
    expect(fn () => app(AkunNasabahService::class)->aktivasi($this->lembaga, [...profilValid(), 'no_hp' => '081311112222', 'password' => 'Lembaga2026ok']))
        ->toThrow(AktivasiTidakTersedia::class);

    expect(AkunNasabah::count())->toBe(0);
});

it('login web dan token akun lembaga lama dijawab sama persis dengan password salah', function () {
    $akun = AkunNasabah::factory()->create(['nasabah_id' => $this->lembaga->id, 'no_hp' => '081300000321']);
    $siswa = AkunNasabah::factory()->create(['no_hp' => '081300000999']);

    $lembagaWeb = dariIb()->postJson('/api/v1/nasabah/login', ['no_hp' => $akun->no_hp, 'password' => 'Provita2026'])->assertStatus(422);
    $salahWeb = dariIb()->postJson('/api/v1/nasabah/login', ['no_hp' => $siswa->no_hp, 'password' => 'SalahSekali1'])->assertStatus(422);

    $lembagaToken = denganToken(null)->postJson('/api/v1/nasabah/token', ['no_hp' => $akun->no_hp, 'password' => 'Provita2026', 'device_name' => 'HP'])->assertStatus(422);
    $salahToken = denganToken(null)->postJson('/api/v1/nasabah/token', ['no_hp' => $siswa->no_hp, 'password' => 'SalahSekali1', 'device_name' => 'HP'])->assertStatus(422);

    expect($lembagaWeb->json())->toBe($salahWeb->json())
        ->and($lembagaToken->json())->toBe($salahToken->json())
        ->and($lembagaWeb->json('message'))->toBe(AuthNasabahController::PESAN_GAGAL)
        ->and($akun->tokens()->count())->toBe(0)
        ->and($akun->riwayatLogin()->where('berhasil', true)->count())->toBe(0);
});

it('sesi cookie dan token yang sudah ada langsung 401 di request berikutnya', function () {
    $guru = Nasabah::factory()->create(['jenis' => 'guru']);
    $akun = AkunNasabah::factory()->create(['nasabah_id' => $guru->id]);
    $token = tokenNasabah($akun);

    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();
    sebagaiNasabah($akun->refresh())->getJson('/api/v1/nasabah/me')->assertOk();

    jadikanLembagaLangsung($guru);

    denganToken($token)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken($token)->getJson('/api/v1/nasabah/rekening')->assertUnauthorized();
    sebagaiNasabah($akun->refresh())->getJson('/api/v1/nasabah/me')->assertUnauthorized();

    expect($akun->refresh()->bisaLogin())->toBeFalse();
});

it('panel tidak menerbitkan kode aktivasi untuk lembaga', function () {
    $teller = userWithRole('teller');

    $this->actingAs($teller)->postJson("/nasabah/{$this->lembaga->id}/kode-aktivasi", ['ganti' => true])
        ->assertStatus(422)
        ->assertJsonPath('errors.kode.0', 'Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga, jadi kode aktivasi tidak bisa diterbitkan.');

    expect(fn () => app(KodeAktivasiService::class)->terbitkan($this->lembaga, $teller, true, fn () => ''))
        ->toThrow(ValidationException::class);

    expect(KodeAktivasi::count())->toBe(0);
});

it('penerbitan massal tidak mencakup lembaga', function () {
    $this->lembaga->update(['kelas' => 'X AKL 1']);
    $siswa = Nasabah::factory()->create(['jenis' => 'siswa', 'kelas' => 'X AKL 1']);

    $this->actingAs(userWithRole('teller'))->postJson('/nasabah/kode-aktivasi', ['kelas' => ['X AKL 1'], 'ganti' => false])->assertOk();

    expect(KodeAktivasi::pluck('nasabah_id')->all())->toBe([$siswa->id]);
});

it('detail nasabah lembaga: tanpa status kode, akun lama tetap tampil dan bisa direset', function () {
    $teller = userWithRole('teller');
    AkunNasabah::factory()->create(['nasabah_id' => $this->lembaga->id, 'no_hp' => '081300000321']);

    $this->actingAs($teller)->get("/nasabah/{$this->lembaga->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('kodeAktivasi', null)
            ->where('akunIb.no_hp', '081300000321'));

    $this->actingAs($teller)->post("/nasabah/{$this->lembaga->id}/reset-akun-ib")
        ->assertRedirect("/nasabah/{$this->lembaga->id}")
        ->assertSessionHas('success', 'Akun Internet Banking lama OSIS SMK dihapus. Internet Banking tidak tersedia untuk nasabah lembaga.');

    expect($this->lembaga->akunIb()->exists())->toBeFalse();

    $this->actingAs($teller)->get("/nasabah/{$this->lembaga->id}")
        ->assertInertia(fn (Assert $page) => $page->where('akunIb', null)->where('kodeAktivasi', null));
});
