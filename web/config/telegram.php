<?php

// Notifikasi device The Dude yang down ke Telegram. Isi di satu tempat saja (hosting), supaya pesannya tidak terkirim dua kali.
return [
    'token' => (string) env('TELEGRAM_TOKEN', ''),
    // Akun atau grup penerima; boleh lebih dari satu, dipisah koma.
    'chat' => (string) env('TELEGRAM_CHAT', ''),
    // false = akunnya terpasang, tetapi komputer ini tidak mengirim notifikasi.
    'kirim' => (bool) env('TELEGRAM_KIRIM', true),
    // Device baru dikabarkan DOWN setelah down selama ini; 60 = hanya yang down 1 jam atau lebih (permintaan tim NOC), 0 = langsung.
    'tunda' => 60 * (int) env('TELEGRAM_TUNDA_MENIT', 60),
    // Setelah itu dikabarkan lagi tiap selang ini ("MASIH DOWN 2 JAM", "3 JAM", ...) sampai up; 0 = tidak.
    'ingat' => 60 * (int) env('TELEGRAM_INGAT_MENIT', 60),
    // Map The Dude yang tidak dikabarkan sama sekali (akun pribadi maupun grup); boleh lebih dari satu, dipisah koma.
    'kecuali_map' => (string) env('TELEGRAM_KECUALI_MAP', 'ALFAMART-THC'),
];
