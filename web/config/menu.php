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
 * 'satu' => true bersama 'anak': di sidebar tampil sebagai satu menu biasa yang membuka anak pertama yang boleh dibuka.
 * 'kartu' => 'nama.route' bersama 'satu': menunya membuka halaman kartu itu (views/kartu-menu), yang isinya 'anak' yang boleh dibuka;
 * halaman kartunya boleh dibuka siapa saja yang punya izin ke salah satu 'anak'.
 * 'kecuali' => 'pola.rute*' (atau daftar pola): menu tidak ikut menyala di rute itu, karena rute itu punya menu sendiri.
 * 'tujuan' + 'parameter': beberapa menu memakai 'route' yang sama; alamatnya route(tujuan, parameter), dan yang menyala
 * hanya yang parameternya sama dengan data halaman yang sedang dibuka.
 */
return [
    'Main Menu' => [
        ['nama' => 'Dashboard', 'ikon' => 'dasbor', 'route' => 'dashboard', 'jadi' => true],
        // Satu menu untuk Device Monitoring dan keempat halaman trafik; pindah halaman lewat navbar di dalamnya (kerangka/nav_analisis).
        // Izinnya tetap dua: 'pemantauan-jaringan' dan 'analisis-trafik'.
        [
            'nama' => 'Traffic Analytics', 'ikon' => 'grafik', 'jadi' => true, 'satu' => true,
            'anak' => [
                ['nama' => 'Network Monitoring', 'route' => 'pemantauan', 'kecuali' => 'pemantauan.zte*', 'jadi' => true, 'slug' => 'pemantauan-jaringan'],
                ['nama' => 'Traffic Monitoring', 'route' => 'trafik', 'kecuali' => ['trafik.nms*', 'trafik.layar*', 'trafik.alert*'], 'jadi' => true, 'slug' => 'analisis-trafik'],
                ['nama' => 'NMS Management', 'route' => 'trafik.nms', 'jadi' => true, 'slug' => 'analisis-trafik'],
                ['nama' => 'Screen', 'route' => 'trafik.layar', 'jadi' => true, 'slug' => 'analisis-trafik'],
                ['nama' => 'Alert', 'route' => 'trafik.alert', 'jadi' => true, 'slug' => 'analisis-trafik'],
            ],
        ],
        // Slug sengaja sama dengan Network Monitoring di atas: satu centang di Hak Akses.
        ...(env('NETMON_ZTE_AKTIF', false) ? [['nama' => 'NetMon ZTE', 'ikon' => 'denyut', 'route' => 'pemantauan.zte', 'jadi' => true, 'slug' => 'pemantauan-jaringan']] : []),
        // Slug baru dengan alasan yang sama.
        [
            'nama' => 'Infrastructure', 'ikon' => 'server', 'jadi' => true, 'satu' => true, 'kartu' => 'kartu-infrastruktur',
            'anak' => [
                // Slug dua yang pertama sengaja sama: satu centang di Hak Akses untuk dua halaman.
                ['nama' => 'Data Rak DC', 'route' => 'infrastruktur', 'kecuali' => 'infrastruktur.interkoneksi*', 'jadi' => true, 'slug' => 'infrastruktur-rak-dc', 'ikon' => 'server', 'warna' => 'biru'],
                ['nama' => 'Data Center & Interkoneksi', 'route' => 'infrastruktur.interkoneksi', 'jadi' => true, 'slug' => 'infrastruktur-rak-dc', 'ikon' => 'tukar', 'warna' => 'hijau'],
                ['nama' => 'Jalur Backbone', 'ikon' => 'jaringan', 'warna' => 'toska'],
                ['nama' => 'FTTX', 'ikon' => 'gelombang', 'warna' => 'ungu'],
                ['nama' => 'Jartaplok', 'ikon' => 'antena', 'warna' => 'kuning'],
                ['nama' => 'Jartup', 'ikon' => 'kunci', 'warna' => 'merah'],
                ['nama' => 'Pelaporan Komdigi', 'ikon' => 'dokumen', 'warna' => 'jingga'],
            ],
        ],
    ],
    'Operations' => [
        ['nama' => 'Incident Management', 'ikon' => 'segitiga', 'route' => 'insiden', 'jadi' => true, 'slug' => 'manajemen-insiden'],
        // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon", jadi hanya Administrator sampai dicentang lagi di Hak Akses.
        ['nama' => 'Maintenance Schedule', 'ikon' => 'kalender-jam', 'route' => 'pemeliharaan', 'jadi' => true, 'slug' => 'jadwal-pemeliharaan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Standard Operating Procedures', 'ikon' => 'dokumen', 'route' => 'sop', 'jadi' => true, 'slug' => 'dokumen-sop'],
        ['nama' => 'Escalation Matrix', 'ikon' => 'papan'],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'The Dude Senior', 'ikon' => 'jaringan', 'route' => 'dude', 'jadi' => true, 'slug' => 'the-dude'],
        // Datanya disinkron dari dev.jwi.id, lihat App\Services\Sinkron::linkGdoc().
        ['nama' => 'Link GDOC', 'ikon' => 'sambung', 'route' => 'link-gdoc', 'jadi' => true, 'slug' => 'link-gdoc'],
        ['nama' => 'Device Access', 'ikon' => 'anak-kunci', 'route' => 'akses-perangkat', 'jadi' => true, 'slug' => 'akses-perangkat'],
        [
            'nama' => 'Downtime All Customer', 'ikon' => 'jam', 'jadi' => true, 'satu' => true, 'kartu' => 'kartu-downtime',
            'anak' => [
                // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon", jadi hanya Administrator sampai dicentang lagi di Hak Akses.
                ['nama' => 'Retail', 'route' => 'downtime-retail', 'jadi' => true, 'slug' => 'downtime-retail', 'ikon' => 'toko', 'warna' => 'biru'],
                ['nama' => 'Corporate', 'route' => 'downtime-corporate', 'jadi' => true, 'slug' => 'downtime-corporate', 'ikon' => 'gedung', 'warna' => 'ungu'],
            ],
        ],
        // Slug baru dengan alasan yang sama.
        ['nama' => 'Device Delivery', 'ikon' => 'truk', 'route' => 'pengiriman', 'jadi' => true, 'slug' => 'pengiriman-perangkat'],
    ],
    'Task Management' => [
        // Slug lamanya (dulu bernama Main Board) dipertahankan, supaya centang di Hak Akses tidak hilang.
        ['nama' => 'To-Do List', 'ikon' => 'daftar', 'route' => 'papan-tugas', 'jadi' => true, 'slug' => 'main-board'],
    ],
    'Report Management' => [
        // Slug baru: centang lama dibuat sewaktu halamannya masih "Coming soon", jadi hanya Administrator sampai dicentang lagi di Hak Akses.
        ['nama' => 'Daily Report', 'ikon' => 'dokumen', 'route' => 'daily-report', 'jadi' => true, 'slug' => 'laporan-harian'],
        ['nama' => 'Monthly Report', 'ikon' => 'kalender', 'route' => 'monthly-report', 'jadi' => true, 'slug' => 'laporan-bulanan'],
        [
            'nama' => 'Technical Support Report', 'ikon' => 'papan', 'jadi' => true, 'satu' => true, 'kartu' => 'kartu-laporan-teknis',
            'anak' => [
                ['nama' => 'Survey Report', 'route' => 'survei', 'jadi' => true, 'ikon' => 'cari', 'warna' => 'biru'],
                ['nama' => 'Installation Report', 'route' => 'instalasi', 'jadi' => true, 'ikon' => 'colok', 'warna' => 'hijau'],
                ['nama' => 'Troubleshoot Report', 'route' => 'troubleshoot', 'jadi' => true, 'ikon' => 'segitiga', 'warna' => 'kuning'],
                ['nama' => 'Preventive Maintenance', 'route' => 'preventif', 'jadi' => true, 'ikon' => 'kalender-jam', 'warna' => 'ungu'],
            ],
        ],
    ],
    'Master Data' => [
        // Halaman yang dibuka dari kartu di Data Teknis (views/data-teknis) ditaruh di 'anak': menunya tetap satu, izinnya sendiri-sendiri.
        [
            'nama' => 'Data Teknis', 'ikon' => 'database', 'jadi' => true, 'satu' => true,
            'anak' => [
                ['nama' => 'Data Teknis', 'route' => 'data-teknis', 'jadi' => true],
                ['nama' => 'NetMon', 'route' => 'netmon', 'jadi' => true],
                ['nama' => 'Data IP Address', 'route' => 'ip-address', 'jadi' => true],
                ['nama' => 'Data VLAN', 'route' => 'vlan', 'jadi' => true],
                ['nama' => 'FTP Client', 'route' => 'ftp-client', 'jadi' => true],
                ['nama' => 'Network Topology', 'route' => 'topologi', 'jadi' => true, 'slug' => 'topologi-jaringan'],
            ],
        ],
        [
            'nama' => 'Data Pelanggan', 'ikon' => 'orang', 'satu' => true, 'kartu' => 'kartu-pelanggan',
            'anak' => [
                ['nama' => 'Retail', 'slug' => 'data-pelanggan-retail', 'ikon' => 'toko', 'warna' => 'biru'],
                ['nama' => 'Corporate', 'slug' => 'data-pelanggan-corporate', 'ikon' => 'gedung', 'warna' => 'ungu'],
                ['nama' => 'Indibiz', 'slug' => 'data-pelanggan-indibiz', 'ikon' => 'kartu', 'warna' => 'merah'],
                ['nama' => 'TIF 2', 'slug' => 'data-pelanggan-tif-2', 'ikon' => 'bumi-jaringan', 'warna' => 'hijau'],
                ['nama' => 'TIF 3', 'slug' => 'data-pelanggan-tif-3', 'ikon' => 'bumi-jaringan', 'warna' => 'toska'],
                ['nama' => 'TIF 4', 'slug' => 'data-pelanggan-tif-4', 'ikon' => 'bumi-jaringan', 'warna' => 'kuning'],
                ['nama' => 'Vendor Lainnya', 'slug' => 'data-pelanggan-vendor-lainnya', 'ikon' => 'orang', 'warna' => 'jingga'],
            ],
        ],
        // Dulu bagian dari Data Pelanggan; slugnya tetap, supaya centang di Hak Akses tidak hilang.
        ['nama' => 'Data Vendor', 'ikon' => 'gedung', 'route' => 'vendor', 'jadi' => true, 'slug' => 'pelanggan-vendor'],
        [
            'nama' => 'Data Toko', 'ikon' => 'toko', 'jadi' => true, 'satu' => true, 'kartu' => 'kartu-toko',
            'anak' => [
                ['nama' => 'Alfamidi', 'route' => 'alfamidi', 'jadi' => true, 'logo' => 'img/alfamidi.png', 'warna' => 'merah'],
                ['nama' => 'Lawson', 'route' => 'lawson', 'jadi' => true, 'logo' => 'img/lawson.png', 'warna' => 'biru'],
                ['nama' => 'Data AP', 'route' => 'data-ap', 'jadi' => true, 'ikon' => 'antena', 'warna' => 'toska'],
            ],
        ],
    ],
    'Management' => [
        // Dulu Team Performance; slugnya tetap, supaya centang di Hak Akses tidak hilang.
        ['nama' => 'KPI NOC Shift', 'ikon' => 'orang', 'slug' => 'team-performance'],
        // Isinya disalin otomatis dari wiki.jwi.id, lihat App\Services\Wiki\WikiSinkron.
        ['nama' => 'Wiki JWI', 'ikon' => 'buku', 'route' => 'wiki', 'jadi' => true, 'slug' => 'wiki-jwi'],
        ['nama' => 'Learning Modules', 'ikon' => 'layar', 'route' => 'modul', 'jadi' => true, 'slug' => 'modul-pembelajaran'],
    ],
    'Information' => [
        ['nama' => 'Users', 'ikon' => 'orang', 'route' => 'pengguna', 'jadi' => true],
        ['nama' => 'Access Rights', 'ikon' => 'kunci', 'route' => 'hak-akses', 'jadi' => true, 'admin' => true],
        ['nama' => 'Account Settings', 'ikon' => 'orang-atur', 'route' => 'profil', 'jadi' => true, 'polos' => true],
    ],
];
