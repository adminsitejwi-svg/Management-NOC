{{-- Halaman kartu sebuah menu (Infrastructure, Technical Support Report, Downtime All Customer, Data Pelanggan, Data Toko), tampilannya seperti Data Teknis.
     Kartunya 'anak' menu itu di config/menu.php yang boleh dibuka akun ini; menunya dikenali dari nama rutenya ('kartu'). --}}
@php
    $anak = app(App\Services\MenuSamping::class)->semua()->where('kartu', request()->route()->getName())->filter(auth()->user()->bisaMembuka(...));
    $kartu = $anak->map(fn (array $m) => ['url' => ($m['jadi'] ?? false) ? $m['url'] : null] + $m);
@endphp
@include('kartu-menu', ['judul' => __($anak->first()['induk'])])
