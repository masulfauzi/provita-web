<?php

use Illuminate\Support\Facades\Route;

/*
| IP klien menentukan kunci batas percobaan per IP. X-Forwarded-For dibaca dari kanan, melewati
| alamat yang dipercaya (config/trustedproxy.php).
*/

beforeEach(function () {
    Route::get('/uji-ip', fn () => request()->ip());

    $this->ip = fn (string $remote, string $xff) => $this->call('GET', '/uji-ip', server: ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => $xff])->getContent();
});

it('bawaan: pemanggil langsung selalu dipercaya', function () {
    expect(config('trustedproxy.proxies'))->toBe('*')
        // Cloudflare tersambung langsung ke PHP: nilai palsu kiriman klien diabaikan.
        ->and(($this->ip)('172.64.0.1', '9.9.9.9, 203.0.113.7'))->toBe('203.0.113.7')
        // Cloudflare lalu proxy lokal: yang terbaca IP Cloudflare, bukan IP klien.
        ->and(($this->ip)('127.0.0.1', '9.9.9.9, 203.0.113.7, 172.64.0.1'))->toBe('172.64.0.1')
        // Klien menghubungi server langsung: IP bisa dipalsukan.
        ->and(($this->ip)('203.0.113.7', '9.9.9.9'))->toBe('9.9.9.9');
});

it('daftar proxy: IP klien benar di semua rangkaian dan tidak bisa dipalsukan', function () {
    config(['trustedproxy.proxies' => '127.0.0.1, 172.64.0.0/13']);

    expect(($this->ip)('172.64.0.1', '9.9.9.9, 203.0.113.7'))->toBe('203.0.113.7')
        ->and(($this->ip)('127.0.0.1', '9.9.9.9, 203.0.113.7, 172.64.0.1'))->toBe('203.0.113.7')
        ->and(($this->ip)('203.0.113.7', '9.9.9.9'))->toBe('203.0.113.7');
});
