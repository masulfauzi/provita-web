<?php

/**
 * Skrip bantu untuk tests/Feature/BukaRekeningLembagaBersamaanTest.php: dua proses PHP terpisah
 * membuka rekening untuk lembaga yang sama pada saat bersamaan.
 *
 *   php tests/Support/buka-lembaga.php setup
 *   php tests/Support/buka-lembaga.php buka <nasabah_id>
 *   php tests/Support/buka-lembaga.php hitung <nasabah_id>
 */

use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Rekening\Services\RekeningService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$aksi = $argv[1] ?? null;

if ($aksi === 'setup') {
    $nasabah = Nasabah::forceCreate(['nomor' => 'NSB-'.random_int(100000, 999999), 'nama' => 'Lembaga uji bersamaan', 'jenis' => Nasabah::LEMBAGA, 'is_active' => true]);
    echo $nasabah->id;
} elseif ($aksi === 'buka') {
    // Tahan 500ms setiap kali membaca rekening aktif nasabah, supaya kedua proses pasti sudah
    // lolos pemeriksaan awal (di luar transaksi) sebelum salah satunya menyimpan rekening.
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'from `rekening`') && str_contains($query->sql, '`status`')) {
            usleep(500_000);
        }
    });

    try {
        app(RekeningService::class)->buka(Nasabah::findOrFail($argv[2]), JenisRekening::kode(JenisRekening::TABUNGAN), 10000);
        echo 'OK';
    } catch (ValidationException) {
        echo 'DITOLAK';
    }
} elseif ($aksi === 'hitung') {
    echo Rekening::query()->where('nasabah_id', $argv[2])->where('status', Rekening::AKTIF)->count();
}
