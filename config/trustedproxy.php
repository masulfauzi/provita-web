<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proxy tepercaya
    |--------------------------------------------------------------------------
    |
    | Dibaca middleware TrustProxies bawaan Laravel. IP klien (batas percobaan, log) diambil dari
    | X-Forwarded-For, dilewati dari kanan selama alamatnya ada di daftar ini.
    |
    | "*" = percaya pada siapa pun yang tersambung langsung ke PHP. Aman hanya bila server tidak bisa
    | dihubungi tanpa lewat proxy; selain itu klien bisa memalsukan IP-nya. Lebih aman: daftar IP/CIDR
    | proxy dipisah koma (proxy lokal + rentang Cloudflare), lihat README bagian "IP klien".
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: '*',

];
