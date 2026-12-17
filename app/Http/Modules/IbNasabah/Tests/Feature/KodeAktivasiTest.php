<?php

use App\Http\Modules\IbNasabah\Controllers\HapusAkunController;
use App\Http\Modules\IbNasabah\Exceptions\KodeAktivasiTidakBerlaku;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\Models\Activity;

const PESAN_KODE = 'Data aktivasi tidak cocok. Periksa NISN/No. nasabah, nomor rekening, dan kode aktivasi.';

beforeEach(function () {
    $this->siswa = Nasabah::factory()->create(['nomor' => 'NSB-000123', 'nisn' => '0090025039', 'nama' => 'Ayu Lestari', 'no_hp' => null]);
    Rekening::factory()->create(['nasabah_id' => $this->siswa->id, 'nomor' => '25039']);
    $this->petugas = User::factory()->create();
});

function wajibKode(bool $wajib = true): void
{
    config(['ib.kode_aktivasi.wajib' => $wajib]);
}

function terbitkanKode(Nasabah $nasabah, bool $ganti = true): string
{
    return app(KodeAktivasiService::class)->terbitkan($nasabah, User::factory()->create(), $ganti, fn () => '')['slip']['kode'];
}

function cekKode(mixed $kode, string $identitas = '0090025039', string $rekening = '25039', string $ip = '127.0.0.1')
{
    return denganToken(null)->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/nasabah/aktivasi/cek', [
        'identitas' => $identitas, 'no_rekening' => $rekening, 'kode_aktivasi' => $kode,
    ]);
}

function aktivasiKode(?string $token, array $ubah = [])
{
    return denganToken(null)->postJson('/api/v1/nasabah/aktivasi', profilValid([
        'aktivasi_token' => $token,
        'no_hp' => '081311112222', 'no_hp_confirmation' => '081311112222',
        'password' => 'Ayu2026ok', 'password_confirmation' => 'Ayu2026ok',
        'persetujuan' => true, ...$ubah,
    ]));
}

it('wajib: aktivasi tanpa sesi berhasil, kode habis dan tidak bisa dipakai lagi', function () {
    wajibKode();
    $kode = terbitkanKode($this->siswa);

    $token = cekKode($kode)->assertOk()->assertJsonPath('data.nama', 'Ayu Lestari')->json('data.aktivasi_token');
    expect(KodeAktivasi::sole()->dipakai_at)->toBeNull();

    aktivasiKode($token, ['kode_pos' => '1'])->assertStatus(422);
    expect(KodeAktivasi::sole()->dipakai_at)->toBeNull();

    aktivasiKode($token)->assertCreated();
    expect(KodeAktivasi::sole()->dipakai_at)->not->toBeNull();

    // Akun aktif: 409 walau kodenya sudah terpakai.
    cekKode($kode)->assertStatus(409)->assertJsonPath('kode', 'SUDAH_AKTIVASI');

    app(AkunNasabahService::class)->resetAkun($this->siswa, $this->petugas);
    cekKode($kode)->assertStatus(422)->assertJsonPath('message', PESAN_KODE);
    cekKode(terbitkanKode($this->siswa))->assertOk();
});

it('wajib: aktivasi dengan sesi web', function () {
    wajibKode();
    $isi = ['identitas' => '0090025039', 'no_rekening' => '25039', 'kode_aktivasi' => terbitkanKode($this->siswa)];

    dariIb()->postJson('/api/v1/nasabah/aktivasi/cek', $isi)->assertOk()->assertJsonMissingPath('data.aktivasi_token');
    expect(json_encode(session()->all()))->not->toContain($isi['kode_aktivasi']);

    dariIb()->postJson('/api/v1/nasabah/aktivasi', profilValid([
        'no_hp' => '081311112222', 'no_hp_confirmation' => '081311112222', 'password' => 'Ayu2026ok',
        'password_confirmation' => 'Ayu2026ok', 'persetujuan' => true,
    ]))->assertCreated();
});

it('kode dibaca tanpa membedakan huruf, spasi, dan tanda hubung', function (Closure $ubah) {
    wajibKode();
    cekKode($ubah(terbitkanKode($this->siswa)))->assertOk();
})->with([
    'apa adanya' => [fn ($k) => $k],
    'huruf kecil' => [fn ($k) => strtolower($k)],
    'tanpa strip' => [fn ($k) => str_replace('-', '', $k)],
    'spasi' => [fn ($k) => ' '.implode(' ', str_split(str_replace('-', '', $k), 2)).' '],
    'strip panjang' => [fn ($k) => str_replace('-', '–', $k)],
]);

it('wajib: kode kosong ditolak sebelum identitas diperiksa, tanpa mengurangi percobaan', function (mixed $kode) {
    wajibKode();

    foreach (['0090025039', '0000000000'] as $identitas) {
        cekKode($kode, $identitas)->assertStatus(422)->assertExactJson([
            'message' => 'Kode aktivasi wajib diisi. Minta kode ke teller Bank Mini.',
            'errors' => ['kode_aktivasi' => ['Kode aktivasi wajib diisi. Minta kode ke teller Bank Mini.']],
        ]);
    }

    cekKode('AAAA-AAAA')->assertJsonPath('sisa_percobaan', 4);
})->with([null, '', ' - ', [['x']]]);

it('wajib: field kode tidak dikirim sama sekali juga ditolak', function () {
    wajibKode();
    denganToken(null)->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => '0090025039', 'no_rekening' => '25039'])
        ->assertStatus(422)->assertJsonPath('errors.kode_aktivasi.0', 'Kode aktivasi wajib diisi. Minta kode ke teller Bank Mini.');
});

it('wajib: semua penyebab gagal dijawab sama persis', function () {
    wajibKode();
    $lain = Nasabah::factory()->create();
    $kode = terbitkanKode($this->siswa);

    $kasus = [
        'identitas salah' => [$kode, '1234567890', '25039'],
        'rekening salah' => [$kode, '0090025039', '999'],
        'kode salah' => ['AAAA-AAAA', '0090025039', '25039'],
        'kode milik orang lain' => [terbitkanKode($lain), '0090025039', '25039'],
    ];
    $harap = ['message' => PESAN_KODE, 'errors' => ['identitas' => [PESAN_KODE]], 'sisa_percobaan' => 4];

    foreach ($kasus as [$k, $identitas, $rekening]) {
        Cache::flush();
        cekKode($k, $identitas, $rekening)->assertStatus(422)->assertExactJson($harap);
    }

    $this->travel(15)->days();
    Cache::flush();
    cekKode($kode)->assertStatus(422)->assertExactJson($harap);
});

it('wajib: 409 hanya bila identitas dan rekening cocok', function () {
    wajibKode();
    AkunNasabah::factory()->create(['nasabah_id' => $this->siswa->id]);

    cekKode('AAAA-AAAA')->assertStatus(409);
    cekKode('AAAA-AAAA', rekening: '999')->assertStatus(422);
});

it('kode baru menggantikan yang lama, dan langkah 2 dengan kode yang diganti ditolak', function () {
    wajibKode();
    $lama = terbitkanKode($this->siswa);
    $token = cekKode($lama)->json('data.aktivasi_token');
    $baru = terbitkanKode($this->siswa);

    expect(KodeAktivasi::count())->toBe(1);
    cekKode($lama)->assertStatus(422);
    aktivasiKode($token)->assertForbidden()->assertJsonPath('kode', 'VERIFIKASI_DIPERLUKAN');
    expect(AkunNasabah::count())->toBe(0);

    aktivasiKode(cekKode($baru)->json('data.aktivasi_token'))->assertCreated();
});

it('langkah 2 ditolak bila kode kedaluwarsa setelah langkah 1', function () {
    wajibKode();
    $kode = terbitkanKode($this->siswa);
    $this->travelTo(KodeAktivasi::sole()->berlaku_sampai->subMinute());
    $token = cekKode($kode)->assertOk()->json('data.aktivasi_token');
    $this->travel(2)->minutes();

    aktivasiKode($token)->assertForbidden();
    expect(AkunNasabah::count())->toBe(0);
});

it('saklar dinyalakan di antara langkah 1 dan 2: harus verifikasi ulang dengan kode', function () {
    wajibKode(false);
    $token = cekKode(null)->assertOk()->json('data.aktivasi_token');
    wajibKode();

    aktivasiKode($token)->assertForbidden();
});

it('transaksi aktivasi memeriksa ulang kode dan batal seluruhnya bila kode sudah dipakai', function () {
    wajibKode();
    terbitkanKode($this->siswa);
    $baris = KodeAktivasi::sole();
    $baris->update(['dipakai_at' => now()]);

    $data = profilValid(['no_hp' => '081311112222', 'password' => 'Ayu2026ok']);
    expect(fn () => app(AkunNasabahService::class)->aktivasi($this->siswa, $data, $baris->id))->toThrow(KodeAktivasiTidakBerlaku::class)
        ->and(fn () => app(AkunNasabahService::class)->aktivasi($this->siswa, $data))->toThrow(KodeAktivasiTidakBerlaku::class)
        ->and(AkunNasabah::count())->toBe(0);
});

it('saklar mati: kode apa pun diabaikan, dan sisa kode hangus setelah aktivasi', function (mixed $kiriman) {
    wajibKode(false);
    $kode = terbitkanKode($this->siswa);

    cekKode($kiriman, rekening: '999')->assertStatus(422)->assertJsonPath('message', 'NISN/No. nasabah atau nomor rekening tidak cocok.');
    aktivasiKode(cekKode($kiriman)->assertOk()->json('data.aktivasi_token'))->assertCreated();
    expect(KodeAktivasi::count())->toBe(0);

    // Saklar lalu dinyalakan dan akun direset: kode lama tidak boleh berlaku lagi.
    wajibKode();
    app(AkunNasabahService::class)->resetAkun($this->siswa, $this->petugas);
    cekKode($kode)->assertStatus(422);
})->with([null, 'AAAA-AAAA', [['x']]]);

it('wajib: batas gagal per identitas berlaku dari semua IP, sama untuk identitas tidak dikenal', function (string $identitas) {
    wajibKode();
    config(['ib.kode_aktivasi.maks_gagal' => 6]);
    $kode = terbitkanKode($this->siswa);

    foreach (range(1, 6) as $i) {
        cekKode('AAAA-AAAA', $identitas, ip: "10.0.0.{$i}")->assertStatus(422)->assertJsonPath('sisa_percobaan', min(4, 6 - $i));
    }

    $respons = cekKode($kode, $identitas, ip: '10.0.0.99')->assertStatus(429);
    expect($respons->json('retry_after'))->toBeGreaterThan(60)->toBeLessThanOrEqual(300)
        ->and($respons->headers->get('Retry-After'))->toBe((string) $respons->json('retry_after'));

    // Terkunci sebentar saja.
    $this->travel(5)->minutes();
    cekKode($kode)->assertOk();
})->with(['0090025039', '1234567890']);

it('wajib: bentuk penulisan lain dari identitas tidak memberi jatah percobaan baru', function () {
    wajibKode();
    config(['ib.kode_aktivasi.maks_gagal' => 2]);
    $kode = terbitkanKode($this->siswa);

    cekKode($kode, 'nsb-000123')->assertOk();
    cekKode($kode, '000123')->assertOk();
    cekKode('AAAA-AAAA', '000123', ip: '10.0.0.1')->assertStatus(422);
    cekKode('AAAA-AAAA', 'NSB-000123', ip: '10.0.0.2')->assertStatus(422);
    cekKode($kode, 'nsb-000123', ip: '10.0.0.3')->assertStatus(429);
    cekKode($kode, '０0９0025039', ip: '10.0.0.4')->assertStatus(422);
});

it('pesan hapus akun sesuai saklar', function (bool $wajib, string $pesan) {
    wajibKode($wajib);
    $akun = AkunNasabah::factory()->create(['nasabah_id' => $this->siswa->id]);

    denganToken(tokenNasabah($akun))->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])
        ->assertOk()->assertExactJson(['message' => $pesan]);

    cekKode('AAAA-AAAA')->assertStatus($wajib ? 422 : 200);
})->with([[false, HapusAkunController::PESAN], [true, HapusAkunController::PESAN_WAJIB_KODE]]);

it('kode hanya disimpan sebagai HMAC dan tidak masuk log; pemakaian tercatat', function () {
    wajibKode();
    $kode = terbitkanKode($this->siswa);
    $polos = str_replace('-', '', $kode);

    expect($kode)->toMatch('/^['.KodeAktivasiService::ALFABET.']{4}-['.KodeAktivasiService::ALFABET.']{4}$/');
    aktivasiKode(cekKode($kode)->json('data.aktivasi_token'))->assertCreated();

    $isi = json_encode(KodeAktivasi::sole()->getAttributes()).Activity::all()->toJson();
    expect($isi)->not->toContain($kode)->not->toContain($polos)
        ->and(KodeAktivasi::sole()->kode_hash)->not->toBe(hash('sha256', $polos));

    $log = Activity::where('event', 'pakai_kode_aktivasi')->sole();
    expect($log->subject_id)->toBe($this->siswa->id)->and($log->causer_id)->toBe(AkunNasabah::sole()->id);
});

it('kode tidak tersimpan sebagai old input saat validasi gagal tanpa Accept JSON', function () {
    wajibKode();
    dariIb()->post('/api/v1/nasabah/aktivasi/cek', ['identitas' => '0090025039', 'kode_aktivasi' => 'RAHA-SIAA'])->assertRedirect();

    expect(session()->getOldInput('identitas'))->toBe('0090025039')
        ->and(json_encode(session()->all()))->not->toContain('RAHA-SIAA');
});

it('kode tetap berlaku setelah rotasi APP_KEY dengan APP_PREVIOUS_KEYS', function () {
    wajibKode();
    $kode = terbitkanKode($this->siswa);
    $lama = app('encrypter')->getKey();

    app()->instance('encrypter', (new Encrypter(random_bytes(32), 'AES-256-CBC'))->previousKeys([$lama]));
    expect(app(KodeAktivasiService::class)->cocok($this->siswa, $kode))->not->toBeNull();
});
