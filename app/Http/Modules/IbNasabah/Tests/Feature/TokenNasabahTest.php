<?php

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\LoginNasabah;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\TokenNasabahService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->nasabah = Nasabah::factory()->create(['nis' => '25041', 'nama' => 'Rizky Ramadhan']);
    $this->rekening = Rekening::factory()->create(['nasabah_id' => $this->nasabah->id]);
    $this->akun = AkunNasabah::factory()->create(['nasabah_id' => $this->nasabah->id, 'no_hp' => '081234567890']);
    $this->isian = ['no_hp' => '081234567890', 'password' => 'Provita2026', 'device_name' => 'Samsung A15'];
});

it('menerbitkan token 30 hari tanpa sesi dan mencatat nama perangkat', function () {
    $this->travelTo('2026-12-17 08:00:00');

    $respons = denganToken(null)->postJson('/api/v1/nasabah/token', [...$this->isian, 'no_hp' => '+62 812-3456-7890'])
        ->assertCreated()
        ->assertJsonPath('data.kedaluwarsa', '2027-01-16T08:00:00+07:00')
        ->assertJsonPath('data.nasabah.id', $this->nasabah->id)
        ->assertJsonPath('data.nasabah.no_hp', '081234567890')
        ->assertCookieMissing(config('ib.session.cookie'));

    expect(array_keys($respons->json('data')))->toBe(['token', 'kedaluwarsa', 'nasabah'])
        ->and(PersonalAccessToken::sole()->abilities)->toBe(['nasabah'])
        ->and(PersonalAccessToken::sole()->name)->toBe('Samsung A15')
        ->and(LoginNasabah::sole()->perangkat)->toBe('Samsung A15');

    denganToken($respons->json('data.token'))->getJson('/api/v1/nasabah/me')->assertOk()->assertJsonPath('data.nis', '25041');
    denganToken(null)->getJson('/api/v1/nasabah/me')->assertUnauthorized();

    $this->assertDatabaseHas('activity_log', ['log_name' => 'nasabah', 'event' => 'login', 'causer_id' => $this->akun->id]);
});

it('masa berlaku token bisa diatur', function () {
    $this->travelTo('2026-12-17 08:00:00');
    config(['ib.token.hari_berlaku' => 7]);

    denganToken(null)->postJson('/api/v1/nasabah/token', $this->isian)->assertJsonPath('data.kedaluwarsa', '2026-12-24T08:00:00+07:00');
});

it('device_name wajib; validasi tidak mengurangi percobaan', function () {
    denganToken(null)->postJson('/api/v1/nasabah/token', [...$this->isian, 'device_name' => ''])
        ->assertStatus(422)->assertJsonValidationErrors(['device_name' => 'Nama perangkat wajib diisi.']);

    denganToken(null)->postJson('/api/v1/nasabah/token', [...$this->isian, 'password' => 'salah'])->assertJsonPath('sisa_percobaan', 4);
});

it('batas gagal login dihitung bersama untuk web dan token', function () {
    foreach ([4, 3, 2] as $sisa) {
        denganToken(null)->postJson('/api/v1/nasabah/token', [...$this->isian, 'password' => 'salah'])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'No. HP atau password salah.',
                'errors' => ['no_hp' => ['No. HP atau password salah.']],
                'sisa_percobaan' => $sisa,
            ]);
    }

    foreach ([1, 0] as $sisa) {
        dariIb()->postJson('/api/v1/nasabah/login', ['no_hp' => '+6281234567890', 'password' => 'salah'])->assertJsonPath('sisa_percobaan', $sisa);
    }

    dariIb()->postJson('/api/v1/nasabah/login', ['no_hp' => '081234567890', 'password' => 'Provita2026'])->assertStatus(429);
    $respons = denganToken(null)->postJson('/api/v1/nasabah/token', $this->isian)->assertStatus(429);

    expect($respons->json('retry_after'))->toBeInt()
        ->and((int) $respons->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and(PersonalAccessToken::count())->toBe(0)
        ->and(LoginNasabah::where('berhasil', false)->where('perangkat', 'Samsung A15')->count())->toBe(3);
});

it('akun atau nasabah nonaktif tidak bisa meminta token', function () {
    $this->nasabah->update(['is_active' => false]);

    denganToken(null)->postJson('/api/v1/nasabah/token', $this->isian)->assertStatus(422)->assertJsonPath('message', 'No. HP atau password salah.');
});

it('token kedaluwarsa, salah, tanpa masa berlaku, atau tanpa ability nasabah ditolak', function () {
    $token = tokenNasabah($this->akun);
    $this->travel(29)->days();
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();
    $this->travel(2)->days();
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertUnauthorized();

    $token = tokenNasabah($this->akun);
    denganToken($token.'x')->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken('acak')->getJson('/api/v1/nasabah/me')->assertUnauthorized();

    $lain = $this->akun->createToken('lain', ['lain'], now()->addDay())->plainTextToken;
    denganToken($lain)->getJson('/api/v1/nasabah/me')->assertUnauthorized();

    $abadi = $this->akun->createToken('abadi', ['nasabah'])->plainTextToken;
    denganToken($abadi)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
});

it('menonaktifkan akun atau nasabah langsung memblokir token', function (string $siapa) {
    $token = tokenNasabah($this->akun);
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();

    $this->{$siapa}->update(['is_active' => false]);

    denganToken($token)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
})->with(['akun', 'nasabah']);

it('DELETE token dan logout hanya mencabut token yang dipakai', function (string $method, string $url) {
    $hp = tokenNasabah($this->akun, perangkat: 'HP');
    $tablet = tokenNasabah($this->akun, perangkat: 'Tablet');

    denganToken($hp)->json($method, $url)->assertNoContent();

    denganToken($hp)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken($tablet)->getJson('/api/v1/nasabah/me')->assertOk();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'nasabah', 'event' => 'logout']);
})->with([['DELETE', '/api/v1/nasabah/token'], ['POST', '/api/v1/nasabah/logout']]);

it('DELETE token dari sesi web ditolak dan sesi tetap berjalan', function () {
    sebagaiNasabah($this->akun)->deleteJson('/api/v1/nasabah/token')->assertStatus(400);
    sebagaiNasabah($this->akun)->getJson('/api/v1/nasabah/me')->assertOk();
});

it('ganti password lewat token: token ini tetap, token lain dan sesi web dicabut', function () {
    $hp = tokenNasabah($this->akun);
    $tablet = tokenNasabah($this->akun);

    denganToken($hp)->putJson('/api/v1/nasabah/password', ['password_lama' => 'Provita2026', 'password' => 'Baru2026x', 'password_confirmation' => 'Baru2026x'])
        ->assertOk()
        ->assertExactJson(['message' => 'Password berhasil diganti.']);

    denganToken($hp)->getJson('/api/v1/nasabah/me')->assertOk();
    denganToken($tablet)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken(null)->postJson('/api/v1/nasabah/token', $this->isian)->assertStatus(422);

    sebagaiNasabah($this->akun->refresh(), 0)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
});

it('ganti password dari sesi web mencabut semua token akun itu saja', function () {
    $hp = tokenNasabah($this->akun);
    $tablet = tokenNasabah($this->akun);
    $tokenLain = tokenNasabah(AkunNasabah::factory()->create());

    denganToken(null);
    sebagaiNasabah($this->akun)->putJson('/api/v1/nasabah/password', ['password_lama' => 'Provita2026', 'password' => 'Baru2026x', 'password_confirmation' => 'Baru2026x'])->assertOk();

    denganToken($hp)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken($tablet)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    denganToken($tokenLain)->getJson('/api/v1/nasabah/me')->assertOk();
});

it('token tidak terbit bila password berubah atau akun direset setelah kredensial diperiksa', function () {
    $diperiksa = AkunNasabah::find($this->akun->id);
    app(AkunNasabahService::class)->gantiPassword($this->akun, 'Baru2026x');
    expect(app(TokenNasabahService::class)->terbitkan($diperiksa, 'HP'))->toBeNull();

    $diperiksa = AkunNasabah::find($this->akun->id);
    app(AkunNasabahService::class)->resetAkun($this->nasabah, User::factory()->create());
    expect(app(TokenNasabahService::class)->terbitkan($diperiksa, 'HP'))->toBeNull()
        ->and(PersonalAccessToken::count())->toBe(0);
});

it('reset akun oleh petugas menghapus semua token', function () {
    $token = tokenNasabah($this->akun);

    denganToken(null);
    $this->actingAs(userWithRole('teller'))->post("/nasabah/{$this->nasabah->id}/reset-akun-ib")->assertSessionHas('success');

    expect(PersonalAccessToken::count())->toBe(0);
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertUnauthorized();
});

it('ganti No. HP dan simpan profil bisa lewat token', function () {
    $token = tokenNasabah($this->akun);

    denganToken($token)->putJson('/api/v1/nasabah/profil', profilValid())->assertOk()->assertJsonPath('data.kota', 'Kota Semarang');
    denganToken($token)->putJson('/api/v1/nasabah/no-hp', ['password' => 'Provita2026', 'no_hp' => '085700001111', 'no_hp_confirmation' => '085700001111'])->assertOk();
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk()->assertJsonPath('data.no_hp', '085700001111');
});

it('token petugas ditolak di semua endpoint nasabah', function () {
    $petugas = userWithRole('bendahara');
    $tokens = [
        $petugas->createToken('panel')->plainTextToken,
        $petugas->createToken('panel', ['nasabah'], now()->addDay())->plainTextToken,
    ];

    foreach ($tokens as $token) {
        foreach (['me', 'profil', 'rekening', "rekening/{$this->rekening->id}", "rekening/{$this->rekening->id}/mutasi"] as $path) {
            denganToken($token)->getJson("/api/v1/nasabah/{$path}")->assertUnauthorized();
        }

        denganToken($token)->deleteJson('/api/v1/nasabah/token')->assertUnauthorized();
        denganToken($token)->postJson('/api/v1/nasabah/logout')->assertUnauthorized();
    }

    expect($petugas->tokens()->count())->toBe(2);
});

it('token nasabah ditolak di semua route auth:sanctum petugas', function () {
    // Wakil routes/api.php modul, dengan middleware yang sama seperti ModuleServiceProvider.
    Route::prefix('api/v1')->middleware(['api', 'auth:sanctum'])->get('/uji-modul', fn () => 'ok');
    $token = tokenNasabah($this->akun);

    denganToken($token)->getJson('/api/v1/auth/user')->assertUnauthorized();
    denganToken($token)->deleteJson('/api/v1/auth/token')->assertUnauthorized();
    denganToken($token)->getJson('/api/v1/uji-modul')->assertUnauthorized();
    denganToken($token)->get('/dashboard')->assertRedirect('/login');
    denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();

    $petugas = User::factory()->create()->createToken('panel')->plainTextToken;
    denganToken($petugas)->getJson('/api/v1/auth/user')->assertOk();
    denganToken($petugas)->getJson('/api/v1/uji-modul')->assertOk();
});

it('semua route API di luar nasabah memakai auth:sanctum kecuali login token petugas', function () {
    $route = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/') && ! str_starts_with($r->uri(), 'api/v1/nasabah'))
        ->reject(fn ($r) => $r->uri() === 'api/v1/sanctum/csrf-cookie' || ($r->uri() === 'api/v1/auth/token' && in_array('POST', $r->methods(), true)));

    expect($route)->not->toBeEmpty();
    $route->each(fn ($r) => expect($r->gatherMiddleware())->toContain('auth:sanctum'));
});

it('batas permintaan token dihitung per akun, bukan per IP', function () {
    $akunLain = AkunNasabah::factory()->create();
    $token = tokenNasabah($this->akun);
    $tokenLain = tokenNasabah($akunLain);

    foreach (range(1, 60) as $i) {
        denganToken($token)->getJson('/api/v1/nasabah/me')->assertOk();
    }

    denganToken($token)->getJson('/api/v1/nasabah/me')->assertStatus(429);
    denganToken($tokenLain)->getJson('/api/v1/nasabah/me')->assertOk();

    // Login web akun yang sama memakai jatah yang sama.
    denganToken(null);
    sebagaiNasabah($this->akun)->getJson('/api/v1/nasabah/me')->assertStatus(429);
});

it('request tanpa token tetap dibatasi per IP sebelum ditolak', function () {
    foreach (range(1, 60) as $i) {
        denganToken('1|salah')->getJson('/api/v1/nasabah/me')->assertUnauthorized();
    }

    denganToken('1|salah')->getJson('/api/v1/nasabah/me')->assertStatus(429);
});

it('login web tidak menerima request tanpa sesi walaupun membawa token', function () {
    $token = tokenNasabah($this->akun);

    denganToken($token)->postJson('/api/v1/nasabah/login', ['no_hp' => '081234567890', 'password' => 'Provita2026'])->assertStatus(419);
});

it('token kedaluwarsa dibersihkan, token petugas tanpa masa berlaku tidak', function () {
    tokenNasabah($this->akun);
    User::factory()->create()->createToken('panel');
    $this->travel(32)->days();

    $this->artisan('sanctum:prune-expired --hours=24')->assertSuccessful();

    expect(PersonalAccessToken::sole()->tokenable_type)->toBe(User::class);
    $this->artisan('schedule:list')->expectsOutputToContain('sanctum:prune-expired');
});
