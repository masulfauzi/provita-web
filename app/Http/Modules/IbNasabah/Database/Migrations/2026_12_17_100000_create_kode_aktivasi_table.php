<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode aktivasi Internet Banking dari teller. Satu nasabah paling banyak satu baris: menerbitkan
 * kode baru menggantikan yang lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kode_aktivasi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nasabah_id')->unique()->constrained('nasabah')->cascadeOnDelete();
            // HMAC-SHA256 dengan kunci aplikasi; kode aslinya tidak pernah disimpan.
            $table->char('kode_hash', 64);
            $table->timestamp('berlaku_sampai')->nullable();
            $table->timestamp('dipakai_at')->nullable();
            $table->foreignUuid('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kode_aktivasi');
    }
};
