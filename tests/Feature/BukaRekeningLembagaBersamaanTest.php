<?php

use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;

/*
| Dua proses PHP terpisah membuka rekening untuk lembaga yang sama pada saat bersamaan: hanya satu
| yang boleh berhasil (aturan satu rekening aktif diperiksa di dalam lock baris nasabah). Butuh
| MySQL/MariaDB sungguhan, lihat PenarikanBersamaanTest.
*/

it('dua pembukaan rekening lembaga bersamaan hanya menghasilkan satu rekening aktif', function () {
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => env('TEST_MYSQL_DATABASE'),
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'ACTIVITYLOG_ENABLED' => 'false',
    ];

    $php = PHP_BINARY;
    $script = base_path('tests/Support/buka-lembaga.php');

    Process::env($env)->path(base_path())->timeout(120)->run([$php, 'artisan', 'migrate:fresh', '--force'])->throw();
    Process::env($env)->path(base_path())->run([$php, 'artisan', 'db:seed', '--class=Tests\\DataWajibSeeder', '--force'])->throw();
    $nasabahId = trim(Process::env($env)->run([$php, $script, 'setup'])->throw()->output());

    $results = Process::pool(fn (Pool $pool) => [
        $pool->env($env)->command([$php, $script, 'buka', $nasabahId]),
        $pool->env($env)->command([$php, $script, 'buka', $nasabahId]),
    ])->start()->wait();

    $outputs = $results->collect()->map(fn ($result) => trim($result->throw()->output()))->sort()->values()->all();

    expect($outputs)->toBe(['DITOLAK', 'OK'])
        ->and(trim(Process::env($env)->run([$php, $script, 'hitung', $nasabahId])->throw()->output()))->toBe('1');
})->group('mysql')->skip(fn () => blank(env('TEST_MYSQL_DATABASE')), 'Set TEST_MYSQL_DATABASE untuk menjalankan test row lock di MySQL.');
