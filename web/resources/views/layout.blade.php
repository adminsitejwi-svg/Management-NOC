@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul') - {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}?v={{ filemtime(public_path('img/favicon.png')) }}">
    {{-- ?v= supaya browser tidak memakai berkas lama dengan susunan halaman yang baru. --}}
    <link rel="preload" href="{{ asset('fonts/plus-jakarta-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ $berkas('css/app.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/kerangka.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/memuat.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/pesan.css') }}">
    @stack('kepala')
    <script src="{{ $berkas('js/tema.js') }}"></script>
    <script src="{{ $berkas('js/sisi.js') }}"></script>
    <script src="{{ $berkas('js/memuat.js') }}"></script>
    <script src="{{ $berkas('js/app.js') }}" defer></script>
    <script src="{{ $berkas('js/kerangka.js') }}" defer></script>
    @if ($lonceng)<script src="{{ $berkas('js/lonceng.js') }}" defer></script>@endif
    <script src="{{ $berkas('js/pembuat-tema.js') }}" defer></script>
    <script src="{{ $berkas('js/dasbor.js') }}" defer></script>
    <script src="{{ $berkas('js/pesan.js') }}" defer></script>
</head>
<body>
    <a class="lompat" href="#isi">{{ __('Lompat ke isi') }}</a>

    @include('kerangka.sidebar')

    <div class="halaman" id="halaman">
        @include('kerangka.navbar')

        <main id="isi" tabindex="-1">
            @yield('isi')
        </main>
        <footer class="kaki">© {{ date('Y') }} JWI Group. {{ __('All rights reserved.') }}</footer>
    </div>

    <script type="application/json" id="kata">{!! json_encode(collect(['Periode ini', 'Sebelumnya', 'tidak ada data', 'Belum ada data.', 'terendah', 'tertinggi', 'terbaru', 'Menampilkan', 'dari', 'gangguan', 'Tampilkan semua', 'Tampilkan per halaman'])->mapWithKeys(fn ($k) => [$k => __($k)]), JSON_HEX_TAG) !!}</script>

    @include('kerangka.pesan')
    @include('kerangka.halaman-terbuka')
    @include('kerangka.keluar-otomatis')
</body>
</html>
