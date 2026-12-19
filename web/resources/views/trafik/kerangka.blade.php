{{-- Kerangka halaman Analisis Trafik: navbar di dalam halaman, gayanya sama dengan Infrastructure. $halaman = nama rute yang sedang dibuka. --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@prepend('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/trafik.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    @if ($d)
        @foreach (['js/chart-4.4.1.js', 'js/nms-grafik.js', 'js/trafik-umum.js', 'js/trafik-detik.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
    @endif
@endprepend

@section('isi')
    <nav class="nav-halaman" aria-label="{{ __('Traffic Analytics') }}">
        {{-- Halaman lain di menu ini ditambahkan di sini. Device & interface yang dipilih ikut terbawa (js/trafik-umum.js). --}}
        @foreach (['trafik' => 'Traffic Monitoring', 'trafik.nms' => 'NMS Management', 'trafik.layar' => 'Screen', 'trafik.alert' => 'Alert'] as $rute => $nama)
            <a href="{{ route($rute) }}" @if ($halaman === $rute) aria-current="page" @endif>{{ $nama }}</a>
        @endforeach
    </nav>

    @yield('trafik')

    @if ($d)
        <dialog class="rak-dialog is-tanya" id="dialog-info" aria-labelledby="judul-info">
            <span class="rak-seru" aria-hidden="true">!</span>
            <h2 id="judul-info"></h2>
            <p id="teks-info"></p>
            <form method="dialog" class="rak-dialog-aksi"><button class="rak-biru">OK</button></form>
        </dialog>
    @endif
@endsection
