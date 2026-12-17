<?php

/*
|--------------------------------------------------------------------------
| Internet Banking nasabah
|--------------------------------------------------------------------------
|
| API untuk frontend provita-ib (ib.<domain>), lihat docs/api-nasabah.md.
|
*/

return [

    // Origin frontend IB untuk CORS (config/cors.php), mis. https://ib.bankprovita.sch.id.
    'url' => env('IB_URL'),

    // Sesi nasabah memakai cookie sendiri agar terpisah dari sesi panel petugas.
    'session' => [
        'cookie' => env('IB_SESSION_COOKIE', 'provita_ib_session'),
        // Domain induk bersama ib.<domain> dan api.<domain>, mis. ".bankprovita.sch.id".
        'domain' => env('IB_SESSION_DOMAIN', env('SESSION_DOMAIN')),
        'lifetime' => (int) env('IB_SESSION_LIFETIME', 15),
    ],

    // Bearer token aplikasi mobile: masa berlaku sejak login (hari).
    'token' => [
        'hari_berlaku' => (int) env('IB_TOKEN_HARI', 30),
    ],

    // Kode jenis rekening => produk di IB (reguler | berjangka | deposito). Kode yang tidak
    // tercantum dianggap reguler.
    'produk' => [
        'tabungan' => 'reguler',
        'wisata' => 'reguler',
        'wisuda' => 'reguler',
        'foto_katalog' => 'reguler',
    ],

    // transaksi.jenis => kategori mutasi di IB.
    'kategori' => [
        'setor' => 'setoran_tunai',
        'tarik' => 'penarikan_tunai',
        'biaya' => 'biaya_admin',
        'bunga' => 'bunga',
        'pindah_keluar' => 'pindah_buku',
        'pindah_masuk' => 'pindah_buku',
        'penutupan' => 'penutupan',
        'pembalik' => 'koreksi',
    ],

    'label_kategori' => [
        'setoran_tunai' => 'Setoran tunai',
        'penarikan_tunai' => 'Penarikan tunai',
        'biaya_admin' => 'Biaya administrasi',
        'bunga' => 'Bunga',
        'pindah_buku' => 'Pindah buku',
        'penutupan' => 'Penutupan rekening',
        'koreksi' => 'Koreksi',
    ],

    // Lama sesi aktivasi (menit) antara verifikasi NISN/rekening dan pengisian data.
    'aktivasi_menit' => 15,

    // Kode aktivasi dari teller. Saklar `wajib` mati: kode diabaikan, aktivasi seperti semula.
    'kode_aktivasi' => [
        'wajib' => filter_var(env('IB_KODE_AKTIVASI_WAJIB', false), FILTER_VALIDATE_BOOL),
        'hari_berlaku' => (int) env('IB_KODE_AKTIVASI_HARI', 14),
        // Jumlah slip terbanyak dalam satu PDF.
        'maks_massal' => 500,
        // Batas gagal per identitas dari semua IP (hanya saat wajib). Jendelanya pendek agar orang
        // lain tidak bisa mengunci nasabah lama-lama.
        'maks_gagal' => (int) env('IB_AKTIVASI_MAKS_GAGAL', 15),
        'menit_gagal' => (int) env('IB_AKTIVASI_MENIT_GAGAL', 5),
    ],

    // Batas gagal login per No. HP dari semua IP, dan batas salah password per akun saat ganti
    // password, ganti No. HP, dan hapus akun.
    'batas_password' => [
        'maks_gagal' => (int) env('IB_LOGIN_MAKS_GAGAL', 20),
        'menit' => (int) env('IB_LOGIN_MENIT_GAGAL', 60),
    ],

    // Batas rentang mutasi & riwayat login.
    'mutasi_maks_bulan' => 3,
    'riwayat_login_disimpan' => 50,
];
