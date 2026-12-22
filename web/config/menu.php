<?php

/*
 * Isi sidebar. Menu tanpa 'route' membuka halaman "Segera hadir"; setelah halamannya jadi,
 * cukup tambahkan 'route' => 'nama.route'. Alamat halaman diambil dari 'nama', kecuali ada 'slug'.
 * Label "Coming soon" di samping nama menu hilang setelah ditambah 'jadi' => true.
 * 'polos' => true: tanpa latar biru saat halamannya dibuka, hanya efek saat ditekan.
 * 'admin' => true: hanya untuk Administrator dan tidak bisa dibagikan lewat Hak Akses.
 * Halaman baru otomatis muncul di Hak Akses; sampai dicentang, hanya Administrator yang bisa membukanya.
 * Hak akses disimpan memakai slug, jadi jangan mengganti 'nama' tanpa menambahkan 'slug' lama.
 * 'anak' membuat sub menu yang bisa dibuka-tutup.
 */
return [
    'Main Menu' => [
        ['nama' => 'Dashboard', 'ikon' => 'dasbor', 'route' => 'dashboard'],
        // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon". Isinya data jaringan & pelanggan, jadi dibuka lagi lewat Hak Akses.
        ['nama' => 'Network Monitoring', 'ikon' => 'denyut', 'route' => 'pemantauan', 'jadi' => true, 'slug' => 'pemantauan-jaringan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Network Topology', 'ikon' => 'bola', 'route' => 'topologi', 'jadi' => true, 'slug' => 'topologi-jaringan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Infrastructure', 'ikon' => 'server', 'route' => 'infrastruktur', 'jadi' => true, 'slug' => 'infrastruktur-rak-dc'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Traffic Analytics', 'ikon' => 'grafik', 'route' => 'trafik', 'jadi' => true, 'slug' => 'analisis-trafik'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'SLA Management', 'ikon' => 'perisai', 'route' => 'sla', 'jadi' => true, 'slug' => 'manajemen-sla'],
    ],
    'Operations' => [
        ['nama' => 'Incident Management', 'ikon' => 'segitiga', 'route' => 'insiden', 'jadi' => true, 'slug' => 'manajemen-insiden'],
        ['nama' => 'Problem & Action Tracking', 'ikon' => 'papan'],
        ['nama' => 'Trouble Ticket', 'ikon' => 'tiket'],
        // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon", jadi hanya Administrator sampai dicentang lagi di Hak Akses.
        ['nama' => 'Maintenance Schedule', 'ikon' => 'kalender-jam', 'route' => 'pemeliharaan', 'jadi' => true, 'slug' => 'jadwal-pemeliharaan'],
        ['nama' => 'Change Management', 'ikon' => 'riwayat'],
        ['nama' => 'Standard Operating Procedures', 'ikon' => 'dokumen'],
        ['nama' => 'Escalation Matrix', 'ikon' => 'papan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'The Dude Senior', 'ikon' => 'jaringan', 'route' => 'dude', 'jadi' => true, 'slug' => 'the-dude'],
        [
            'nama' => 'Downtime All Customer', 'ikon' => 'jam', 'baru' => true,
            'anak' => [
                ['nama' => 'Retail', 'slug' => 'downtime-all-customer-retail', 'keterangan' => 'Rekap downtime pelanggan retail: durasi gangguan, jumlah terdampak, penyebab, dan laporan insiden.'],
                ['nama' => 'Corporate', 'slug' => 'downtime-all-customer-corporate', 'keterangan' => 'Rekap downtime pelanggan corporate: durasi gangguan, jumlah terdampak, penyebab, dan laporan insiden.'],
            ],
        ],
    ],
    'Task Management' => [
        ['nama' => 'To-Do List', 'ikon' => 'daftar'],
    ],
    'Report Management' => [
        ['nama' => 'Daily Report', 'ikon' => 'dokumen'],
        ['nama' => 'Weekly Report', 'ikon' => 'kalender'],
        ['nama' => 'Monthly Report', 'ikon' => 'kalender'],
    ],
    'Master Data' => [
        ['nama' => 'Data Teknis', 'ikon' => 'database'],
        ['nama' => 'Data Pelanggan', 'ikon' => 'orang'],
        ['nama' => 'Data Toko', 'ikon' => 'toko', 'anak' => [
            ['nama' => 'Alfamidi', 'logo' => 'img/alfamidi.png'],
            ['nama' => 'Lawson', 'logo' => 'img/lawson.png'],
        ]],
    ],
    'Management' => [
        ['nama' => 'Team Performance', 'ikon' => 'orang'],
        ['nama' => 'Knowledge Base', 'ikon' => 'buku'],
        ['nama' => 'System Settings', 'ikon' => 'gigi'],
    ],
    'Information' => [
        ['nama' => 'Users', 'ikon' => 'orang', 'route' => 'pengguna', 'jadi' => true],
        ['nama' => 'Access Rights', 'ikon' => 'kunci', 'route' => 'hak-akses', 'jadi' => true, 'admin' => true],
        ['nama' => 'Account Settings', 'ikon' => 'orang-atur', 'route' => 'profil', 'jadi' => true, 'polos' => true],
    ],
];
