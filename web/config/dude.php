<?php

// Server The Dude (MikroTik). Aplikasi hanya membaca: /dude print dan menyalin dude.db lewat SSH.
return [
    'host' => env('DUDE_HOST', ''),
    'port' => (int) env('DUDE_PORT', 22),
    'user' => env('DUDE_USER', ''),
    'sandi' => (string) env('DUDE_PASSWORD', ''),
    // Sidik kunci server yang sudah dicocokkan; tanpa ini password tidak dikirim.
    'sidik' => (string) env('DUDE_SIDIK', ''),
];
