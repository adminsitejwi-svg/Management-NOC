<?php

// Cadangan harian: php artisan cadangan:buat (otomatis lewat pantau:jaringan).
return [
    'folder' => array_values(array_filter(array_map('trim', explode(',', (string) env('CADANGAN_FOLDER', ''))))),
    // Cadangan yang lebih tua dari ini dihapus, tetapi 7 yang terbaru selalu disimpan.
    'hari' => max(1, (int) env('CADANGAN_HARI', 14)),
    'mysqldump' => env('MYSQLDUMP', PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump'),
];
