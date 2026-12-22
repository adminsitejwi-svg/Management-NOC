<?php

// Server The Dude (MikroTik). Aplikasi hanya membaca lewat SSH: /dude print, /log print, dan isi dude.db.
return [
    'host' => env('DUDE_HOST', ''),
    'port' => (int) env('DUDE_PORT', 22),
    'user' => env('DUDE_USER', ''),
    'sandi' => (string) env('DUDE_PASSWORD', ''),
    // Sidik kunci server yang sudah dicocokkan; tanpa ini password tidak dikirim.
    'sidik' => (string) env('DUDE_SIDIK', ''),
    // Salinan data untuk halaman web.
    'folder' => storage_path('app/private/dude'),
];
