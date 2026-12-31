{{-- Kerangka halaman Analisis Trafik: berkas dan dialog bersama. Perpindahan antarhalamannya lewat navbar (kerangka/nav_analisis). --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@prepend('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/trafik.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    <script src="{{ $berkas('js/nav-analisis.js') }}" defer></script>
    @if ($d)
        @foreach (['js/chart-4.4.1.js', 'js/nms-grafik.js', 'js/trafik-umum.js', 'js/trafik-detik.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
    @endif
@endprepend

@section('isi')
    @include('kerangka.nav_analisis')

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
