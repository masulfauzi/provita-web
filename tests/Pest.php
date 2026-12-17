<?php

use App\Http\Middleware\AutentikasiNasabah;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\Kas\Models\SesiKas;
use App\Http\Modules\Kas\Services\SesiKasService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Test di tests/Feature dan app/Http/Modules/{Modul}/Tests memakai TestCase
| Laravel dengan database yang di-refresh setiap test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', '../app/Http/Modules/*/Tests');

/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

/**
 * User aktif dengan permission tertentu (permission dibuat bila belum ada).
 */
function userWithPermissions(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

/**
 * User aktif dengan peran tertentu, setelah role & permission disinkronkan.
 */
function userWithRole(string $role): User
{
    if (Permission::count() === 0) {
        (new RolePermissionSeeder)->run();
    }

    return User::factory()->create()->assignRole($role);
}

/**
 * Membuka sesi kas tanggal transaksi aktif agar petugas bisa bertransaksi. Tanpa daftar
 * petugas, satu siswa piket dibuat otomatis.
 *
 * @param  list<string>  $petugas  id nasabah siswa piket
 */
function bukaSesiKas(int|string $modal = 0, array $petugas = []): SesiKas
{
    return app(SesiKasService::class)->buka($modal, $petugas ?: [Nasabah::factory()->create(['jenis' => 'siswa'])->id]);
}

/**
 * Permintaan dari frontend Internet Banking (origin stateful Sanctum), sudah login sebagai
 * akun nasabah tersebut dengan versi sesi saat ini.
 */
function sebagaiNasabah(AkunNasabah $akun, ?int $versiSesi = null)
{
    return test()->actingAs($akun, 'nasabah')
        ->withSession([AutentikasiNasabah::KUNCI_VERSI => $versiSesi ?? $akun->versi_sesi])
        ->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
}

/**
 * Permintaan dari frontend Internet Banking tanpa login.
 */
function dariIb()
{
    return test()->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
}

/**
 * Permintaan aplikasi mobile: Bearer token saja, tanpa Origin, cookie, atau sesi. Guard dikosongkan
 * karena test client memakai aplikasi yang sama antar-request; tanpa ini akun request sebelumnya
 * masih tersimpan di guard dan token tidak sungguh-sungguh diperiksa.
 */
function denganToken(?string $token)
{
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    test()->flushHeaders()->flushSession();

    return $token === null ? test() : test()->withToken($token);
}

/**
 * Login aplikasi mobile sungguhan lewat POST /nasabah/token.
 */
function tokenNasabah(AkunNasabah $akun, string $password = 'Provita2026', string $perangkat = 'Samsung A15'): string
{
    return denganToken(null)
        ->postJson('/api/v1/nasabah/token', ['no_hp' => $akun->no_hp, 'password' => $password, 'device_name' => $perangkat])
        ->assertCreated()
        ->json('data.token');
}

/**
 * Isian data pribadi IB yang valid (PUT /nasabah/profil, POST /nasabah/aktivasi).
 */
function profilValid(array $ubah = []): array
{
    return [
        'tempat_lahir' => 'Semarang',
        'tanggal_lahir' => '2008-03-14',
        'jenis_kelamin' => 'L',
        'alamat_jalan' => 'Jl. Sidodadi Barat No. 8',
        'rt' => '003',
        'rw' => '005',
        'kelurahan' => 'Karangkidul',
        'kecamatan' => 'Semarang Tengah',
        'kota' => 'Kota Semarang',
        'kode_pos' => '50136',
        'email' => 'rizky@example.com',
        'wali_nama' => 'Slamet Riyadi',
        'wali_hubungan' => 'ayah',
        'wali_hp' => '081298765432',
        ...$ubah,
    ];
}
