<?php

use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Pengaturan\Database\Seeders\PengaturanSeeder;
use App\Http\Modules\Pengaturan\Services\PengaturanService;
use App\Http\Modules\Rekening\Exports\RekeningExport;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/*
| Ekspor Excel daftar rekening (GET /rekening/ekspor, izin rekening.ekspor, khusus bendahara).
| File hasil unduhan dibuka lagi dengan PhpSpreadsheet untuk memeriksa isinya.
*/

beforeEach(function () {
    $this->seed(PengaturanSeeder::class);
    app(PengaturanService::class)->setMany(['nama_bank' => 'Bank Provita Uji']);
    $this->travelTo('2026-12-18 11:56:30');

    $this->bendahara = userWithRole('bendahara');
    $this->tabungan = JenisRekening::kode(JenisRekening::TABUNGAN);
    $this->wisata = JenisRekening::factory()->create(['kode' => 'wisata', 'nama' => 'Tabungan Wisata', 'prefix' => '41']);

    $this->budi = Nasabah::factory()->create(['nomor' => 'NSB-000001', 'nama' => 'Budi Santoso', 'nis' => '24001', 'nisn' => '0012345678', 'kelas' => 'X TKJ 1']);
    $this->citra = Nasabah::factory()->create(['nomor' => 'NSB-000002', 'nama' => 'Citra Lestari', 'nis' => '24002', 'nisn' => null, 'kelas' => 'XI AK 2']);
    $this->osis = Nasabah::factory()->create([
        'nomor' => 'NSB-000003', 'nama' => 'OSIS SMK', 'jenis' => Nasabah::LEMBAGA,
        'nis' => null, 'nisn' => null, 'jenis_kelamin' => null, 'kelas' => 'X TKJ 9',
    ]);

    $buat = fn (Nasabah $nasabah, string $nomor, string $saldo, array $data = []) => Rekening::factory()
        ->for($nasabah)->saldoAwal($saldo)->create(['nomor' => $nomor, 'tanggal_buka' => '2026-11-02', ...$data]);

    $this->r1 = $buat($this->budi, '0012345678', '1250000.50');
    $this->r2 = $buat($this->budi, '410012345678', '300000.00', ['jenis_rekening_id' => $this->wisata->id]);
    $this->r3 = $buat($this->citra, '24002', '0.00', ['status' => Rekening::TUTUP, 'tanggal_tutup' => '2026-12-01']);
    $this->r4 = $buat($this->osis, '000003', '75000.00');
});

function unduhEkspor(array $query = [], $user = null): TestResponse
{
    $response = test()->actingAs($user ?? test()->bendahara)->get('/rekening/ekspor?'.http_build_query($query));

    // Di aplikasi file sementara dihapus setelah dikirim (deleteFileAfterSend); di test tidak
    // pernah dikirim, jadi dihapus di akhir test.
    if ($response->baseResponse instanceof BinaryFileResponse) {
        $path = $response->baseResponse->getFile()->getPathname();
        test()->beforeApplicationDestroyed(fn () => @unlink($path));
    }

    return $response;
}

function bacaEkspor(TestResponse $response): Worksheet
{
    $response->assertOk();

    return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
}

/**
 * Nomor rekening di baris data (mulai baris 7) sampai sebelum baris Total.
 *
 * @return list<string>
 */
function nomorEkspor(Worksheet $sheet): array
{
    $nomor = [];

    for ($baris = RekeningExport::BARIS_JUDUL + 1; $sheet->getCell("A{$baris}")->getValue() !== 'Total'; $baris++) {
        $nomor[] = $sheet->getCell("B{$baris}")->getValue();
    }

    return $nomor;
}

it('bendahara otomatis mendapat izin ekspor, teller tidak', function () {
    expect($this->bendahara->can('rekening.ekspor'))->toBeTrue()
        ->and(userWithRole('teller')->can('rekening.ekspor'))->toBeFalse()
        ->and(userWithRole('admin')->can('rekening.ekspor'))->toBeFalse();
});

it('mengunduh xlsx dengan nama file waktu aplikasi dan tanpa cache', function () {
    $response = unduhEkspor()->assertOk()
        ->assertDownload('rekening_2026-12-18_1156.xlsx')
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(config('app.timezone'))->toBe('Asia/Jakarta');
});

it('isi file: kop, kolom, nilai, format, dan total', function () {
    $sheet = bacaEkspor(unduhEkspor());

    expect($sheet->getTitle())->toBe('Data Rekening')
        ->and($sheet->getCell('A1')->getValue())->toBe('Bank Provita Uji')
        ->and($sheet->getCell('A2')->getValue())->toBe('Data Rekening')
        ->and($sheet->getCell('A3')->getValue())->toBe('Diekspor 18 Desember 2026 11.56 WIB oleh '.$this->bendahara->name)
        ->and($sheet->getCell('A4')->getValue())->toBe('Filter: tidak ada (semua rekening, termasuk yang ditutup)')
        ->and($sheet->rangeToArray('A6:L6')[0])->toBe([
            'No', 'Nomor rekening', 'Jenis rekening', 'Nama nasabah', 'No. nasabah', 'Jenis nasabah',
            'NIS/NISN', 'Kelas', 'Status', 'Tanggal buka', 'Tanggal tutup', 'Saldo',
        ]);

    // Urut nomor rekening, sama dengan daftar; termasuk rekening yang ditutup.
    expect(nomorEkspor($sheet))->toBe(['000003', '0012345678', '24002', '410012345678']);

    // Baris 8 = R1 (Budi).
    expect($sheet->getCell('A8')->getValue())->toBe(2)
        ->and($sheet->getCell('B8')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->rangeToArray('B8:I8', null, false, false)[0])->toBe([
            '0012345678', 'Tabungan Pelajar', 'Budi Santoso', 'NSB-000001', 'Siswa', '24001 / 0012345678', 'X TKJ 1', 'Aktif',
        ])
        ->and(Date::excelToDateTimeObject($sheet->getCell('J8')->getValue())->format('Y-m-d'))->toBe('2026-11-02')
        ->and($sheet->getCell('J8')->getStyle()->getNumberFormat()->getFormatCode())->toBe('dd/mm/yyyy')
        ->and($sheet->getCell('K8')->getValue())->toBeNull()
        ->and($sheet->getCell('L8')->getValue())->toBe(1250000.5)
        ->and($sheet->getCell('L8')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getCell('L8')->getStyle()->getNumberFormat()->getFormatCode())->toBe(RekeningExport::FORMAT_RUPIAH)
        ->and($sheet->getCell('L8')->getFormattedValue())->toBe('Rp 1,250,000.50');

    // Baris 9 = R3 (Citra, ditutup, hanya NIS, saldo 0 tetap tertulis 0).
    expect($sheet->rangeToArray('G9:I9', null, false, false)[0])->toBe(['24002', 'XI AK 2', 'Ditutup'])
        ->and(Date::excelToDateTimeObject($sheet->getCell('K9')->getValue())->format('Y-m-d'))->toBe('2026-12-01')
        ->and($sheet->getCell('L9')->getValue())->toEqual(0);

    // Baris total.
    expect($sheet->getCell('A11')->getValue())->toBe('Total')
        ->and($sheet->getCell('B11')->getValue())->toEqual(4)
        ->and($sheet->getCell('B11')->getFormattedValue())->toBe('4 rekening')
        ->and($sheet->getCell('L11')->getValue())->toBe(1625000.5)
        ->and($sheet->getCell('L11')->getStyle()->getNumberFormat()->getFormatCode())->toBe(RekeningExport::FORMAT_RUPIAH)
        ->and($sheet->getHighestRow())->toBe(11)
        ->and($sheet->getHighestColumn())->toBe('L');
});

it('rekening lembaga: kolom NIS/NISN dan kelas kosong', function () {
    $sheet = bacaEkspor(unduhEkspor());

    // Baris 7 = R4 (OSIS), walaupun data lamanya masih punya kelas.
    expect($sheet->rangeToArray('B7:I7', null, false, false)[0])->toBe([
        '000003', 'Tabungan Pelajar', 'OSIS SMK', 'NSB-000003', 'Lembaga', null, null, 'Aktif',
    ])->and($sheet->getCell('L7')->getValue())->toEqual(75000);
});

it('tidak memuat data pribadi selain NIS/NISN dan kelas', function () {
    $sheet = bacaEkspor(unduhEkspor());
    $isi = collect($sheet->toArray(null, false, false))->flatten()->filter()->implode('|');

    foreach (['alamat', 'no_hp', 'nik', 'tanggal_lahir', 'tempat_lahir', 'nama_orang_tua'] as $kolom) {
        if (filled($this->budi->{$kolom})) {
            expect($isi)->not->toContain((string) $this->budi->{$kolom});
        }
    }
});

it('filter jenis, status, dan pencarian sama dengan daftar rekening', function (array $query, array $nomor, string $filter) {
    $query = array_map(fn ($v) => $v === ':wisata' ? $this->wisata->id : $v, $query);

    $sheet = bacaEkspor(unduhEkspor($query));

    expect(nomorEkspor($sheet))->toBe($nomor)
        ->and($sheet->getCell('A4')->getValue())->toBe("Filter: {$filter}")
        ->and($sheet->getCell('A'.(RekeningExport::BARIS_JUDUL + count($nomor) + 1))->getValue())->toBe('Total');

    // Daftar di halaman Rekening dengan filter yang sama menampilkan rekening yang sama.
    $this->actingAs($this->bendahara)->get('/rekening?'.http_build_query($query))
        ->assertInertia(fn (Assert $page) => $page->where('items.total', count($nomor))
            ->where('items.data', fn ($data) => collect($data)->pluck('nomor')->all() === $nomor));
})->with([
    'jenis' => [['jenis_rekening_id' => ':wisata'], ['410012345678'], 'jenis Tabungan Wisata'],
    'status aktif' => [['status' => 'aktif'], ['000003', '0012345678', '410012345678'], 'status aktif'],
    'status ditutup' => [['status' => 'tutup'], ['24002'], 'status ditutup'],
    'cari nama' => [['search' => 'budi'], ['0012345678', '410012345678'], 'pencarian "budi"'],
    'cari NIS' => [['search' => '24002'], ['24002'], 'pencarian "24002"'],
    'cari NISN' => [['search' => '0012345678'], ['0012345678', '410012345678'], 'pencarian "0012345678"'],
    'cari no. nasabah' => [['search' => 'NSB-000003'], ['000003'], 'pencarian "NSB-000003"'],
    'gabungan' => [['search' => 'budi', 'status' => 'aktif', 'jenis_rekening_id' => ':wisata'], ['410012345678'], 'pencarian "budi"; jenis Tabungan Wisata; status aktif'],
    'tidak ada hasil' => [['search' => 'tidak-ada'], [], 'pencarian "tidak-ada"'],
]);

it('hasil kosong tetap punya baris total 0', function () {
    $sheet = bacaEkspor(unduhEkspor(['search' => 'tidak-ada']));

    expect($sheet->getCell('A7')->getValue())->toBe('Total')
        ->and($sheet->getCell('B7')->getValue())->toEqual(0)
        ->and($sheet->getCell('L7')->getValue())->toEqual(0);
});

it('filter tidak valid ditolak', function () {
    unduhEkspor(['status' => 'hapus'])->assertSessionHasErrors('status');
    unduhEkspor(['jenis_rekening_id' => 'bukan-uuid'])->assertSessionHasErrors('jenis_rekening_id');
});

it('teller dan pengguna tanpa izin ekspor ditolak 403', function () {
    unduhEkspor([], userWithRole('teller'))->assertForbidden();
    unduhEkspor([], userWithPermissions('rekening.lihat'))->assertForbidden();
    unduhEkspor([], userWithRole('admin'))->assertForbidden();

    // Izin ekspor tanpa izin lihat rekening juga ditolak (route berada di grup rekening.lihat).
    unduhEkspor([], userWithPermissions('rekening.ekspor'))->assertForbidden();

    expect(Activity::query()->where('event', 'ekspor')->count())->toBe(0);
});

it('rute ekspor tidak tertangkap /rekening/{rekening}', function () {
    expect(route('rekening.ekspor', absolute: false))->toBe('/rekening/ekspor');

    unduhEkspor()->assertOk()->assertDownload();
});

it('tombol Ekspor Excel hanya untuk pengguna berizin', function () {
    $this->actingAs($this->bendahara)->get('/rekening')
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', fn ($p) => collect($p)->contains('rekening.ekspor')));

    $this->actingAs(userWithRole('teller'))->get('/rekening')
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', fn ($p) => ! collect($p)->contains('rekening.ekspor')));
});

it('ekspor tercatat di log aktivitas tanpa data pribadi', function () {
    unduhEkspor(['search' => 'Budi Santoso', 'jenis_rekening_id' => $this->wisata->id, 'status' => 'aktif']);

    $log = Activity::query()->where('log_name', 'rekening')->where('event', 'ekspor')->sole();

    expect($log->causer_id)->toBe($this->bendahara->id)
        ->and($log->description)->toBe('Ekspor data rekening ke Excel (1 rekening)')
        // toEqual: kolom JSON MySQL tidak menjaga urutan kunci.
        ->and($log->properties->all())->toEqual([
            'format' => 'xlsx',
            'pencarian' => true,
            'jenis_rekening' => 'Tabungan Wisata',
            'status' => 'aktif',
            'jumlah_rekening' => 1,
        ])
        ->and($log->properties['pencarian'])->toBeTrue()
        ->and($log->properties['jumlah_rekening'])->toBe(1)
        ->and(json_encode($log->toArray()))->not->toContain('Budi')->not->toContain('0012345678');
});

it('ratusan rekening dibaca per potongan dengan memori terbatas', function () {
    activity()->withoutLogging(function () {
        $jenis = $this->tabungan->id;

        foreach (Nasabah::factory()->count(600)->create() as $i => $nasabah) {
            Rekening::query()->insert([
                'id' => (string) Str::uuid(), 'nomor' => sprintf('9%09d', $i), 'nasabah_id' => $nasabah->id,
                'jenis_rekening_id' => $jenis, 'saldo_awal' => '0.00', 'saldo' => '1000.00', 'status' => 'aktif',
                'tanggal_buka' => '2026-11-02', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    $kueri = 0;
    DB::listen(function ($query) use (&$kueri) {
        if (str_contains($query->sql, 'from "rekening"') || str_contains($query->sql, 'from `rekening`')) {
            $kueri++;
        }
    });

    gc_collect_cycles();
    memory_reset_peak_usage();
    $awal = memory_get_usage();

    $response = unduhEkspor();
    $puncak = memory_get_peak_usage() - $awal;

    $sheet = bacaEkspor($response);

    // 604 rekening dengan potongan 500: dua kueri data (chunk berhenti saat potongan kurang dari 500).
    expect($sheet->getCell('A611')->getValue())->toBe('Total')
        ->and($sheet->getCell('B611')->getValue())->toEqual(604)
        ->and($sheet->getCell('L611')->getValue())->toBe(600 * 1000 + 1625000.5)
        ->and($kueri)->toBe(2)
        // Batas longgar (terukur ±21 MB untuk 604 rekening) untuk mendeteksi bila semua data dimuat sekaligus.
        ->and($puncak)->toBeLessThan(32 * 1024 * 1024);
});
