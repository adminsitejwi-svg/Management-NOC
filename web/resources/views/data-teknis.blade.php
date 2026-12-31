{{-- Data Teknis: kartu menu; tampilannya di kartu-menu. --}}
@php
    // Setelah halamannya jadi, tambahkan 'route' => 'nama.route' di sini dan di config/menu.php: kartunya bisa ditekan dan tulisannya
    // menjadi Aktif. Kartu yang halamannya tidak dicentang di Hak Akses tidak ditampilkan.
    $boleh = app(App\Services\MenuSamping::class)->semua()->filter(auth()->user()->bisaMembuka(...))->pluck('route');
    $kartu = collect([
        ['nama' => 'NetMon', 'ikon' => 'aktivitas', 'warna' => 'hijau', 'route' => 'netmon'],
        ['nama' => 'Data IP Address', 'ikon' => 'bola', 'warna' => 'biru', 'route' => 'ip-address'],
        ['nama' => 'Data VLAN', 'ikon' => 'jaringan', 'warna' => 'toska', 'route' => 'vlan'],
        ['nama' => 'FTP Client', 'ikon' => 'server', 'warna' => 'ungu', 'route' => 'ftp-client'],
        ['nama' => 'Data Topologi', 'ikon' => 'topologi', 'warna' => 'kuning', 'route' => 'topologi'],
    ])->filter(fn (array $k) => ! isset($k['route']) || $boleh->contains($k['route']))
        ->map(fn (array $k) => $k + ['url' => isset($k['route']) ? route($k['route']) : null]);
@endphp
@include('kartu-menu', ['judul' => __('Data Teknis')])
