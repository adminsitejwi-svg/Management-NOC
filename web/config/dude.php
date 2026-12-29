<?php

// Server The Dude (MikroTik). Aplikasi hanya membaca lewat SSH: /dude print, /log print, dan isi dude.db.
return [
    'host' => env('DUDE_HOST', ''),
    'port' => (int) env('DUDE_PORT', 22),
    'user' => env('DUDE_USER', ''),
    'sandi' => (string) env('DUDE_PASSWORD', ''),
    // Sidik kunci server yang sudah dicocokkan; tanpa ini password tidak dikirim.
    'sidik' => (string) env('DUDE_SIDIK', ''),
    // Map berisi toko, untuk persen toko up dan down di dashboard (dipisah koma).
    'peta_toko' => explode(',', (string) env('DUDE_PETA_TOKO', 'ALFAMIDI - GMT,LASWON - GMT,ALFAMART-THC')),
    // Salinan data untuk halaman web.
    'folder' => storage_path('app/private/dude'),
];
