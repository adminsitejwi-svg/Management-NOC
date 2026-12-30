<?php

/*
 * Isi sidebar. Menu tanpa 'route' membuka halaman "Segera hadir"; setelah halamannya jadi,
 * cukup tambahkan 'route' => 'nama.route'. Alamat halaman diambil dari 'nama', kecuali ada 'slug'.
 * Label "Coming soon" di samping nama menu hilang setelah ditambah 'jadi' => true.
 * 'polos' => true: tanpa latar biru saat halamannya dibuka, hanya efek saat ditekan.
 * 'admin' => true: hanya untuk Administrator dan tidak bisa dibagikan lewat Hak Akses.
 * Halaman baru otomatis muncul di Hak Akses; sampai dicentang, hanya Administrator yang bisa membukanya.
 * Hak akses disimpan memakai slug, jadi jangan mengganti 'nama' tanpa menambahkan 'slug' lama.
 * 'anak' membuat sub menu yang bisa dibuka-tutup; isinya boleh punya 'anak' lagi.
 * 'kecuali' => 'pola.rute*' (atau daftar pola): menu tidak ikut menyala di rute itu, karena rute itu punya menu sendiri.
 * 'tujuan' + 'parameter': beberapa menu memakai 'route' yang sama; alamatnya route(tujuan, parameter), dan yang menyala
 * hanya yang parameternya sama dengan data halaman yang sedang dibuka.
 */
return [
    'Main Menu' => [
        ['nama' => 'Dashboard', 'ikon' => 'dasbor', 'route' => 'dashboard', 'jadi' => true],
        // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon". Isinya data jaringan & pelanggan, jadi dibuka lagi lewat Hak Akses.
        // Langsung membuka Device Monitoring, tanpa dropdown; pindah PT lewat navbar di dalam halamannya.
        ['nama' => 'Network Monitoring', 'ikon' => 'denyut', 'route' => 'pemantauan', 'kecuali' => 'pemantauan.zte*', 'jadi' => true, 'slug' => 'pemantauan-jaringan'],
        // Slug sengaja sama dengan di atas: satu centang di Hak Akses.
        ...(env('NETMON_ZTE_AKTIF', false) ? [['nama' => 'NetMon ZTE', 'ikon' => 'denyut', 'route' => 'pemantauan.zte', 'jadi' => true, 'slug' => 'pemantauan-jaringan']] : []),
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Network Topology', 'ikon' => 'bola', 'route' => 'topologi', 'jadi' => true, 'slug' => 'topologi-jaringan'],
        // Slug baru dengan alasan yang sama.
        [
            'nama' => 'Infrastructure', 'ikon' => 'server', 'jadi' => true,
            'anak' => [
                // Slug keduanya sengaja sama: satu centang di Hak Akses untuk dua halaman, seperti sebelum dipisah di sidebar.
                ['nama' => 'Data Rak DC', 'route' => 'infrastruktur', 'kecuali' => 'infrastruktur.interkoneksi*', 'jadi' => true, 'slug' => 'infrastruktur-rak-dc'],
                ['nama' => 'Data Center & Interkoneksi', 'route' => 'infrastruktur.interkoneksi', 'jadi' => true, 'slug' => 'infrastruktur-rak-dc'],
                ['nama' => 'Jalur Backbone'],
                ['nama' => 'FTTX'],
                ['nama' => 'Jartaplok'],
                ['nama' => 'Jartup'],
                ['nama' => 'Pelaporan Komdigi'],
            ],
        ],
        // Slug baru dengan alasan yang sama.
        [
            'nama' => 'Traffic Analytics', 'ikon' => 'grafik', 'jadi' => true,
            'anak' => [
                // Slug keempatnya sengaja sama: satu centang di Hak Akses, seperti sebelum dipisah di sidebar.
                ['nama' => 'Traffic Monitoring', 'route' => 'trafik', 'kecuali' => ['trafik.nms*', 'trafik.layar*', 'trafik.alert*'], 'jadi' => true, 'slug' => 'analisis-trafik'],
                ['nama' => 'NMS Management', 'route' => 'trafik.nms', 'jadi' => true, 'slug' => 'analisis-trafik'],
                ['nama' => 'Screen', 'route' => 'trafik.layar', 'jadi' => true, 'slug' => 'analisis-trafik'],
                ['nama' => 'Alert', 'route' => 'trafik.alert', 'jadi' => true, 'slug' => 'analisis-trafik'],
            ],
        ],
        ['nama' => 'SLA Management', 'ikon' => 'perisai'],
    ],
    'Operations' => [
        ['nama' => 'Incident Management', 'ikon' => 'segitiga', 'route' => 'insiden', 'jadi' => true, 'slug' => 'manajemen-insiden'],
        ['nama' => 'Problem & Action Tracking', 'ikon' => 'papan'],
        ['nama' => 'Trouble Ticket', 'ikon' => 'tiket'],
        // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon", jadi hanya Administrator sampai dicentang lagi di Hak Akses.
        ['nama' => 'Maintenance Schedule', 'ikon' => 'kalender-jam', 'route' => 'pemeliharaan', 'jadi' => true, 'slug' => 'jadwal-pemeliharaan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Change Management', 'ikon' => 'riwayat', 'route' => 'perubahan', 'jadi' => true, 'slug' => 'manajemen-perubahan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Standard Operating Procedures', 'ikon' => 'dokumen', 'route' => 'sop', 'jadi' => true, 'slug' => 'dokumen-sop'],
        ['nama' => 'Escalation Matrix', 'ikon' => 'papan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'The Dude Senior', 'ikon' => 'jaringan', 'route' => 'dude', 'jadi' => true, 'slug' => 'the-dude'],
        // Datanya disinkron dari dev.jwi.id, lihat App\Services\Sinkron::linkGdoc().
        ['nama' => 'Link GDOC', 'ikon' => 'sambung', 'route' => 'link-gdoc', 'jadi' => true, 'slug' => 'link-gdoc'],
        ['nama' => 'Device Access', 'ikon' => 'anak-kunci', 'route' => 'akses-perangkat', 'jadi' => true, 'slug' => 'akses-perangkat'],
        [
            'nama' => 'Downtime All Customer', 'ikon' => 'jam', 'jadi' => true,
            'anak' => [
                // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon", jadi hanya Administrator sampai dicentang lagi di Hak Akses.
                ['nama' => 'Retail', 'route' => 'downtime-retail', 'jadi' => true, 'slug' => 'downtime-retail'],
                ['nama' => 'Corporate', 'route' => 'downtime-corporate', 'jadi' => true, 'slug' => 'downtime-corporate'],
            ],
        ],
        ['nama' => 'Device Delivery', 'ikon' => 'truk'],
    ],
    'Task Management' => [
        // Slug lamanya (dulu bernama Main Board) dipertahankan, supaya centang di Hak Akses tidak hilang.
        ['nama' => 'To-Do List', 'ikon' => 'daftar', 'route' => 'papan-tugas', 'jadi' => true, 'slug' => 'main-board'],
    ],
    'Report Management' => [
        ['nama' => 'Daily Report', 'ikon' => 'dokumen'],
        ['nama' => 'Weekly Report', 'ikon' => 'kalender'],
        ['nama' => 'Monthly Report', 'ikon' => 'kalender'],
        [
            'nama' => 'Technical Support Report', 'ikon' => 'papan', 'jadi' => true, // labelnya cukup di sub menunya; namanya tidak muat berdua
            'anak' => [
                ['nama' => 'Survey Report', 'route' => 'survei', 'jadi' => true],
                ['nama' => 'Installation Report', 'route' => 'instalasi', 'jadi' => true],
                ['nama' => 'Troubleshoot Report', 'route' => 'troubleshoot', 'jadi' => true],
                ['nama' => 'Preventive Maintenance', 'route' => 'preventif', 'jadi' => true],
            ],
        ],
    ],
    'Master Data' => [
        ['nama' => 'Data Teknis', 'ikon' => 'database', 'route' => 'data-teknis', 'jadi' => true],
        ['nama' => 'Data Pelanggan', 'ikon' => 'orang'],
        // Dulu bagian dari Data Pelanggan; slugnya tetap, supaya centang di Hak Akses tidak hilang.
        ['nama' => 'Data Vendor', 'ikon' => 'gedung', 'route' => 'vendor', 'jadi' => true, 'slug' => 'pelanggan-vendor'],
        ['nama' => 'Data Toko', 'ikon' => 'toko', 'anak' => [
            ['nama' => 'Alfamidi', 'logo' => 'img/alfamidi.png'],
            ['nama' => 'Lawson', 'logo' => 'img/lawson.png'],
        ]],
    ],
    'Management' => [
        ['nama' => 'Team Performance', 'ikon' => 'orang'],
        ['nama' => 'Knowledge Base', 'ikon' => 'buku'],
        // Isinya disalin otomatis dari wiki.jwi.id, lihat App\Services\Wiki\WikiSinkron.
        ['nama' => 'Wiki JWI', 'ikon' => 'buku', 'route' => 'wiki', 'jadi' => true, 'slug' => 'wiki-jwi'],
        ['nama' => 'Learning Modules', 'ikon' => 'layar', 'route' => 'modul', 'jadi' => true, 'slug' => 'modul-pembelajaran'],
        ['nama' => 'System Settings', 'ikon' => 'gigi'],
    ],
    'Information' => [
        ['nama' => 'Users', 'ikon' => 'orang', 'route' => 'pengguna', 'jadi' => true],
        ['nama' => 'Access Rights', 'ikon' => 'kunci', 'route' => 'hak-akses', 'jadi' => true, 'admin' => true],
        ['nama' => 'Account Settings', 'ikon' => 'orang-atur', 'route' => 'profil', 'jadi' => true, 'polos' => true],
    ],
];
