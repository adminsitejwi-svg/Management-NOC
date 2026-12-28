<?php

/* Sinkron satu arah dari portal dev.jwi.id (app/Controllers/SinkronApi.php di sana). */
return [
    'aktif' => (bool) env('SINKRON_AKTIF', true),              // false = sinkron dimatikan; data yang sudah masuk tetap ada dan bisa diubah di sini
    'url' => rtrim((string) env('SINKRON_URL', ''), '/'),       // mis. https://dev.jwi.id/index.php
    'kunci' => (string) env('SINKRON_KUNCI', ''),               // sama dengan sinkron.kunci di .env portal, minimal 32 karakter
    'menit' => max(1, (int) env('SINKRON_MENIT', 2)),           // jarak antar sinkron
];
