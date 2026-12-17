<?php

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Models\KodeAktivasi;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo('2026-12-17 09:00:00');
    $this->teller = userWithRole('teller');
    $this->siswa = Nasabah::factory()->create(['jenis' => 'siswa', 'kelas' => 'X AKL 1', 'nisn' => '0090025039', 'nama' => 'Ayu Lestari']);
    $this->terbit = fn (bool $ganti = false, ?Nasabah $n = null, ?User $oleh = null) => $this->actingAs($oleh ?? $this->teller)
        ->postJson('/nasabah/'.($n ?? $this->siswa)->id.'/kode-aktivasi', ['ganti' => $ganti]);
    $this->massal = fn (array $kelas, bool $ganti = false) => $this->actingAs($this->teller)
        ->postJson('/nasabah/kode-aktivasi', ['kelas' => $kelas, 'ganti' => $ganti]);
});

it('teller menerbitkan kode: tampil sekali, no-store, tidak ada di props Inertia, sesi, maupun log', function () {
    $respons = ($this->terbit)()->assertCreated()->assertJsonPath('berlaku_sampai', '2026-12-31T23:59:59+07:00');
    $kode = $respons->json('kode');

    expect($respons->headers->get('Cache-Control'))->toContain('no-store')
        ->and(app(KodeAktivasiService::class)->cocok($this->siswa, $kode))->not->toBeNull()
        ->and(substr(base64_decode($respons->json('slip_pdf')), 0, 4))->toBe('%PDF')
        ->and(json_encode(session()->all()))->not->toContain($kode)
        ->and(Activity::all()->toJson())->not->toContain($kode)->not->toContain(str_replace('-', '', $kode));

    $halaman = $this->get("/nasabah/{$this->siswa->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('kodeAktivasi.status', 'berlaku')
            ->where('kodeAktivasi.berlaku_sampai', '2026-12-31T23:59:59+07:00')
            ->where('kodeAktivasi.petugas', $this->teller->name)
            ->missing('kodeAktivasi.kode_hash'));
    expect($halaman->getContent())->not->toContain($kode)->not->toContain(KodeAktivasi::sole()->kode_hash);

    $log = Activity::where('event', 'terbitkan_kode_aktivasi')->sole();
    expect($log->causer_id)->toBe($this->teller->id)->and($log->subject_id)->toBe($this->siswa->id);
});

it('status kode di panel: belum, dipakai, kedaluwarsa', function () {
    $status = fn () => $this->actingAs($this->teller)->get("/nasabah/{$this->siswa->id}")->viewData('page')['props']['kodeAktivasi']['status'];

    expect($status())->toBe('belum');
    ($this->terbit)();
    $this->travel(15)->days();
    expect($status())->toBe('kedaluwarsa');
    KodeAktivasi::sole()->update(['dipakai_at' => now()]);
    expect($status())->toBe('dipakai');
});

it('mengganti kode yang masih berlaku harus dikonfirmasi', function () {
    $lama = ($this->terbit)()->json('kode');

    ($this->terbit)()->assertStatus(422)->assertJsonPath('message', 'Masih ada kode yang berlaku. Konfirmasi dulu untuk menggantinya.');
    expect(app(KodeAktivasiService::class)->cocok($this->siswa, $lama))->not->toBeNull();

    $baru = ($this->terbit)(true)->assertCreated()->json('kode');
    expect(app(KodeAktivasiService::class)->cocok($this->siswa, $lama))->toBeNull()
        ->and(app(KodeAktivasiService::class)->cocok($this->siswa, $baru))->not->toBeNull()
        ->and(KodeAktivasi::count())->toBe(1);
});

it('nasabah nonaktif atau yang sudah punya akun tidak bisa diberi kode', function () {
    ($this->terbit)(false, Nasabah::factory()->nonaktif()->create())->assertStatus(422);

    AkunNasabah::factory()->create(['nasabah_id' => $this->siswa->id]);
    ($this->terbit)()->assertStatus(422);
    expect(KodeAktivasi::count())->toBe(0);
});

it('hanya pemegang permission nasabah.kode_aktivasi', function () {
    ($this->terbit)(false, null, userWithRole('bendahara'))->assertCreated();

    foreach ([userWithRole('admin'), userWithPermissions('nasabah.lihat')] as $user) {
        $this->actingAs($user)->postJson("/nasabah/{$this->siswa->id}/kode-aktivasi")->assertForbidden();
        $this->actingAs($user)->postJson('/nasabah/kode-aktivasi', ['kelas' => ['X AKL 1'], 'ganti' => true])->assertForbidden();
        $this->actingAs($user)->get('/nasabah/kode-aktivasi')->assertForbidden();
    }

    $this->actingAs(userWithPermissions('nasabah.lihat'))->get("/nasabah/{$this->siswa->id}")
        ->assertInertia(fn (Assert $page) => $page->where('kodeAktivasi', null));
});

it('massal: hanya siswa aktif tanpa akun di kelas terpilih; yang masih punya kode dilewati', function () {
    $kedua = Nasabah::factory()->create(['jenis' => 'siswa', 'kelas' => 'X AKL 1']);
    $punyaAkun = Nasabah::factory()->create(['jenis' => 'siswa', 'kelas' => 'X AKL 1']);
    AkunNasabah::factory()->create(['nasabah_id' => $punyaAkun->id]);
    Nasabah::factory()->nonaktif()->create(['jenis' => 'siswa', 'kelas' => 'X AKL 1']);
    Nasabah::factory()->create(['jenis' => 'siswa', 'kelas' => 'XI TKJ 2']);
    $lama = ($this->terbit)()->json('kode');

    $this->actingAs($this->teller)->get('/nasabah/kode-aktivasi')->assertInertia(fn (Assert $page) => $page
        ->component('Nasabah::KodeAktivasi')
        ->where('kelas', [
            ['kelas' => 'X AKL 1', 'belum_aktivasi' => 2, 'kode_berlaku' => 1],
            ['kelas' => 'XI TKJ 2', 'belum_aktivasi' => 1, 'kode_berlaku' => 0],
        ]));

    $respons = ($this->massal)(['X AKL 1'])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Jumlah-Kode', '1');
    expect(substr($respons->getContent(), 0, 4))->toBe('%PDF')
        ->and($respons->headers->get('Cache-Control'))->toContain('no-store')
        ->and(KodeAktivasi::pluck('nasabah_id')->sort()->values()->all())->toBe(collect([$this->siswa->id, $kedua->id])->sort()->values()->all())
        ->and(app(KodeAktivasiService::class)->cocok($this->siswa, $lama))->not->toBeNull();

    $log = Activity::where('event', 'terbitkan_kode_aktivasi_massal')->sole();
    expect($log->properties['nasabah'])->toBe([$kedua->nomor])->and($log->causer_id)->toBe($this->teller->id);

    // Semua sudah punya kode.
    ($this->massal)(['X AKL 1'])->assertStatus(422)->assertJsonValidationErrors('kelas');

    ($this->massal)(['X AKL 1'], true)->assertOk()->assertHeader('X-Jumlah-Kode', '2');
    expect(app(KodeAktivasiService::class)->cocok($this->siswa, $lama))->toBeNull();
});

it('massal: melebihi batas ditolak dan render yang gagal tidak menghanguskan kode lama', function () {
    $lama = ($this->terbit)()->json('kode');
    $service = app(KodeAktivasiService::class);

    expect(fn () => $service->terbitkanMassal(['X AKL 1'], $this->teller, true, fn () => throw new RuntimeException('gagal')))->toThrow(RuntimeException::class)
        ->and($service->cocok($this->siswa, $lama))->not->toBeNull();

    Nasabah::factory()->create(['jenis' => 'siswa', 'kelas' => 'X AKL 1']);
    config(['ib.kode_aktivasi.maks_massal' => 1]);
    ($this->massal)(['X AKL 1'], true)->assertStatus(422);
    ($this->massal)([])->assertStatus(422)->assertJsonPath('message', 'Pilih minimal satu kelas.');
    expect($service->cocok($this->siswa, $lama))->not->toBeNull();
});

it('teks reset akun sesuai saklar', function (bool $wajib, string $akhir) {
    config(['ib.kode_aktivasi.wajib' => $wajib]);
    AkunNasabah::factory()->create(['nasabah_id' => $this->siswa->id]);

    $this->actingAs($this->teller)->post("/nasabah/{$this->siswa->id}/reset-akun-ib")
        ->assertSessionHas('success', "Akun Internet Banking Ayu Lestari direset. Nasabah perlu aktivasi ulang{$akhir}");
    $this->get("/nasabah/{$this->siswa->id}")->assertInertia(fn (Assert $page) => $page->where('kodeWajib', $wajib));
})->with([[false, '.'], [true, ' dengan kode aktivasi baru.']]);
