<?php

/* Sinkron satu arah dari portal dev.jwi.id (app/Controllers/SinkronApi.php di sana). */
return [
    'aktif' => (bool) env('SINKRON_AKTIF', true),              // false = sinkron dimatikan; data yang sudah masuk tetap ada dan bisa diubah di sini
    'link_gdoc' => (bool) env('SINKRON_LINK_GDOC', true),       // Link GDOC punya saklar sendiri, tidak ikut SINKRON_AKTIF
    'url' => rtrim((string) env('SINKRON_URL', ''), '/'),       // mis. https://dev.jwi.id; dengan atau tanpa /index.php sama saja
    'kunci' => (string) env('SINKRON_KUNCI', ''),               // sama dengan sinkron.kunci di .env portal, minimal 32 karakter
    'menit' => max(1, (int) env('SINKRON_MENIT', 2)),           // jarak antar sinkron
];
