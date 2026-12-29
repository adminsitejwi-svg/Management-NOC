<?php

/* Pengaturan halaman Network Monitoring (SNMP). */
return [
    // Community SNMP yang biasa dipakai perangkat, dipisah koma, dari web/.env. Pilihan "Otomatis" mencobanya satu per satu.
    'community' => array_values(array_filter(array_map('trim', explode(',', (string) env('SNMP_COMMUNITY', ''))))),

    // PHP untuk polling di belakang layar.
    'php' => env('PHP_CLI', 'C:/xampp/php/php.exe'),

    // Halaman NetMon ZTE beserta pembacaan OLT otomatisnya. false = dinonaktifkan; akun SSH dan data yang sudah ada tetap tersimpan.
    'zte' => (bool) env('NETMON_ZTE_AKTIF', false),

    // Batas status "Warning".
    'ambang' => [
        'latency' => 200.0,     // ms
        'packet_loss' => 20.0,  // persen
        'cpu' => 90.0,          // persen
        'memory' => 90.0,       // persen
    ],
];
