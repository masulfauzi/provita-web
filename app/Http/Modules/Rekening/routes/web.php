<?php

use App\Http\Modules\Rekening\Controllers\JenisRekeningController;
use App\Http\Modules\Rekening\Controllers\RekeningController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:rekening.lihat')->prefix('rekening')->name('rekening.')->group(function () {
    Route::get('/', [RekeningController::class, 'index'])->name('index');
    Route::get('/cari', [RekeningController::class, 'cari'])->name('cari');
    // Sebelum /{rekening} agar "ekspor" tidak dibaca sebagai ID rekening.
    Route::get('/ekspor', [RekeningController::class, 'ekspor'])->middleware('can:rekening.ekspor')->name('ekspor');
    Route::get('/create', [RekeningController::class, 'create'])->middleware('can:rekening.buka')->name('create');
    Route::post('/', [RekeningController::class, 'store'])->middleware('can:rekening.buka')->name('store');
    Route::get('/{rekening}', [RekeningController::class, 'show'])->name('show');
    Route::post('/{rekening}/tutup', [RekeningController::class, 'tutup'])->middleware('can:rekening.tutup')->name('tutup');
    Route::get('/{rekening}/cetak', [RekeningController::class, 'cetak'])->middleware('can:rekening.cetak')->name('cetak');
    Route::post('/{rekening}/cetak', [RekeningController::class, 'catatCetak'])->middleware('can:rekening.cetak')->name('cetak.catat');
});

Route::middleware('can:jenis_rekening.lihat')->group(function () {
    Route::resource('jenis-rekening', JenisRekeningController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['jenis-rekening' => 'jenisRekening']);

    Route::patch('/jenis-rekening/{jenisRekening}/aktif', [JenisRekeningController::class, 'toggleActive'])
        ->name('jenis-rekening.toggle-active');
});
