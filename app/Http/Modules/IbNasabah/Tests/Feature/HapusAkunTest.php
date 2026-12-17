<?php

use App\Http\Middleware\AutentikasiNasabah;
use App\Http\Modules\IbNasabah\Controllers\HapusAkunController;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\LoginNasabah;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Pengaturan\Database\Seeders\PengaturanSeeder;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Transaksi\Services\TransaksiService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(PengaturanSeeder::class);
    $this->nasabah = Nasabah::factory()->create(['nisn' => '0090025039', 'no_hp' => '081234567890']);
    $this->rekening = Rekening::factory()->create(['nasabah_id' => $this->nasabah->id, 'nomor' => '25039']);
    $this->akun = AkunNasabah::factory()->create(['nasabah_id' => $this->nasabah->id, 'no_hp' => '081234567890']);
    app(TransaksiService::class)->setor($this->rekening, 50000);

    $this->dataBank = fn () => collect(['nasabah', 'rekening', 'transaksi'])
        ->mapWithKeys(fn ($tabel) => [$tabel => DB::table($tabel)->orderBy('id')->get()->map(fn ($baris) => (array) $baris)->all()])
        ->all();
});

it('lewat token: akun dan semua tokennya terhapus, data bank dan akun lain tidak berubah', function () {
    $akunLain = AkunNasabah::factory()->create();
    $hp = tokenNasabah($this->akun, perangkat: 'HP');
    $tablet = tokenNasabah($this->akun, perangkat: 'Tablet');
    $tokenLain = tokenNasabah($akunLain);
    $sebelum = ($this->dataBank)();

    $pesan = denganToken($hp)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])
        ->assertOk()
        ->assertExactJson(['message' => HapusAkunController::PESAN])
        ->json('message');

    expect($pesan)->toContain('sudah dihapus', 'Rekening tabungan dan data transaksi Anda tetap', 'aktivasi lagi')
        ->and(AkunNasabah::sole()->id)->toBe($akunLain->id)
        ->and(PersonalAccessToken::sole()->tokenable_id)->toBe($akunLain->id)
        ->and(LoginNasabah::where('akun_nasabah_id', $this->akun->id)->count())->toBe(0)
        ->and($sebelum['transaksi'])->toHaveCount(1)
        ->and(($this->dataBank)())->toBe($sebelum);

    foreach ([$hp, $tablet] as $token) {
        denganToken($token)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    }

    denganToken($tokenLain)->getJson('/api/v1/nasabah/me')->assertOk();
    denganToken(null)->postJson('/api/v1/nasabah/token', ['no_hp' => '081234567890', 'password' => 'Provita2026', 'device_name' => 'HP'])->assertStatus(422);
});

it('lewat sesi web: sesi ini diakhiri, sesi web lain dan token ditolak', function () {
    $token = tokenNasabah($this->akun);
    // Remember token terisi: logout() biasa akan menyimpan ulang akun yang sudah dihapus.
    $this->akun->forceFill(['remember_token' => 'abc'])->save();

    denganToken(null);
    dariIb()->postJson('/api/v1/nasabah/login', ['no_hp' => '081234567890', 'password' => 'Provita2026'])->assertOk();
    $sesi = session()->all();
    $idSesi = session()->getId();
    $kunciLogin = app('auth')->guard('nasabah')->getName();
    app('auth')->forgetGuards();
    dariIb()->withSession($sesi)->getJson('/api/v1/nasabah/me')->assertOk();

    app('auth')->forgetGuards();
    dariIb()->withSession($sesi)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])
        ->assertOk()
        ->assertExactJson(['message' => HapusAkunController::PESAN]);

    expect(AkunNasabah::count())->toBe(0)
        ->and(PersonalAccessToken::count())->toBe(0)
        ->and(session()->getId())->not->toBe($idSesi)
        ->and($sesi)->toHaveKeys([AutentikasiNasabah::KUNCI_VERSI, $kunciLogin])
        ->and(session()->has(AutentikasiNasabah::KUNCI_VERSI))->toBeFalse()
        ->and(session()->has($kunciLogin))->toBeFalse()
        ->and(session('_token'))->not->toBe($sesi['_token']);

    // Isi sesi lama (mis. peramban lain yang masih login).
    app('auth')->forgetGuards();
    dariIb()->withSession($sesi)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
});

it('password salah, kosong, atau bukan string ditolak dan tidak mengubah apa pun', function (string $cara) {
    $token = tokenNasabah($this->akun);
    $kirim = function (array $isi) use ($cara, $token) {
        $klien = denganToken($cara === 'token' ? $token : null);

        return ($cara === 'token' ? $klien : sebagaiNasabah($this->akun))->postJson('/api/v1/nasabah/akun/hapus', $isi);
    };

    $kirim(['password' => 'salah'])->assertStatus(422)->assertExactJson([
        'message' => 'Password saat ini salah.',
        'errors' => ['password' => ['Password saat ini salah.']],
    ]);
    $kirim([])->assertStatus(422)->assertJsonPath('errors.password', ['Password saat ini wajib diisi.']);
    $kirim(['password' => ['Provita2026']])->assertStatus(422)->assertJsonValidationErrors('password');

    expect(AkunNasabah::count())->toBe(1);
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();
    $this->assertDatabaseMissing('activity_log', ['event' => 'hapus_akun']);
})->with(['token', 'sesi']);

it('tanpa login ditolak, dan percobaan password dibatasi 10 kali per menit', function () {
    denganToken(null)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])->assertUnauthorized();

    $token = tokenNasabah($this->akun);

    foreach (range(1, 10) as $i) {
        denganToken($token)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'salah'])->assertStatus(422);
    }

    denganToken($token)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])->assertStatus(429);
    expect(AkunNasabah::count())->toBe(1);
});

it('nasabah bisa aktivasi lagi dengan No. HP yang sama; permintaan hapus yang terlambat tidak mengenai akun baru', function () {
    $lama = AkunNasabah::find($this->akun->id);
    denganToken(tokenNasabah($this->akun))->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])->assertOk();

    $aktivasi = denganToken(null)->postJson('/api/v1/nasabah/aktivasi/cek', ['identitas' => '0090025039', 'no_rekening' => '25039'])
        ->assertOk()->json('data.aktivasi_token');
    denganToken(null)->postJson('/api/v1/nasabah/aktivasi', profilValid([
        'aktivasi_token' => $aktivasi,
        'no_hp' => '081234567890',
        'no_hp_confirmation' => '081234567890',
        'password' => 'Baru2026ok',
        'password_confirmation' => 'Baru2026ok',
        'persetujuan' => true,
    ]))->assertCreated();

    $baru = AkunNasabah::sole();
    expect($baru->id)->not->toBe($lama->id)
        ->and(app(AkunNasabahService::class)->hapusAkun($lama))->toBeFalse()
        ->and(AkunNasabah::sole()->id)->toBe($baru->id);

    denganToken(tokenNasabah($baru, 'Baru2026ok'))->getJson('/api/v1/nasabah/rekening')->assertOk()->assertJsonPath('data.0.saldo', '50000.00');
});

it('dicatat di log nasabah tanpa password dan halaman Log aktivitas tetap terbuka', function () {
    $bendahara = userWithRole('bendahara');
    $token = tokenNasabah($this->akun);

    // Penyebab masih ada.
    denganToken(null);
    $this->actingAs($bendahara)->get('/log-aktivitas?log_name=nasabah')->assertOk();

    denganToken($token)->postJson('/api/v1/nasabah/akun/hapus', ['password' => 'Provita2026'])->assertOk();

    $log = Activity::where('event', 'hapus_akun')->sole();
    expect($log->log_name)->toBe('nasabah')
        ->and($log->subject_id)->toBe($this->nasabah->id)
        ->and($log->causer_type)->toBe($this->akun->getMorphClass())
        ->and($log->causer_id)->toBe($this->akun->id)
        ->and($log->causer)->toBeNull()
        ->and($log->properties->all())->toBe(['nasabah' => $this->nasabah->nomor, 'no_hp' => '081234567890', 'ip' => '127.0.0.1'])
        ->and(Activity::all()->toJson())->not->toContain('Provita2026')->not->toContain($this->akun->password);

    // Penyebab sudah terhapus, termasuk di entri lama (login).
    denganToken(null);
    $this->actingAs($bendahara)->get('/log-aktivitas?log_name=nasabah')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LogAktivitas::Index')
            ->where('items.data.0.event', 'hapus_akun')
            ->where('items.data.0.causer', null)
            ->where('items.data.1.event', 'login')
            ->where('items.data.1.causer', null));

    $this->actingAs($bendahara)->get("/nasabah/{$this->nasabah->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('akunIb', null));
});
