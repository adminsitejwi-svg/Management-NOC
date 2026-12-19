<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul')</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}?v={{ filemtime(public_path('img/favicon.png')) }}">
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v={{ filemtime(public_path('css/auth.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/memuat.css') }}?v={{ filemtime(public_path('css/memuat.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/pesan.css') }}?v={{ filemtime(public_path('css/pesan.css')) }}">
    <script src="{{ asset('js/tema.js') }}?v={{ filemtime(public_path('js/tema.js')) }}"></script>
    <script src="{{ asset('js/memuat.js') }}?v={{ filemtime(public_path('js/memuat.js')) }}"></script>
    <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
    <script src="{{ asset('js/auth.js') }}?v={{ filemtime(public_path('js/auth.js')) }}" defer></script>
    <script src="{{ asset('js/aurora.js') }}?v={{ filemtime(public_path('js/aurora.js')) }}" defer></script>
    <script src="{{ asset('js/pesan.js') }}?v={{ filemtime(public_path('js/pesan.js')) }}" defer></script>
</head>
<body>
    <canvas id="aurora" aria-hidden="true" hidden></canvas>

    <div class="bingkai">
    <div class="kartu">
        <div class="sampul">
            <p class="kecil">{{ __('Network Operation Center') }}</p>
            <div class="garis"></div>
            <p class="nama">{!! str_replace(' ', '<br> ', e(__('Network Management System'))) !!}</p>
            <p class="ringkas">{{ __('Integrated Customer, Activation & Network Operation Management.') }}</p>
            <p class="kecil kaki">JWI Group · {{ __('Internal Management System') }}</p>
        </div>

        <main class="panel">
            <div class="isi">
                <p class="pembuka">@yield('pembuka')</p>
                <h1>@yield('judul-form', $__env->yieldContent('judul'))</h1>
                <p class="penjelasan">@yield('penjelasan')</p>

                @yield('isi')

                <p class="hak">&copy; {{ date('Y') }} JWI Group. {{ __('All rights reserved.') }}</p>
            </div>
        </main>
    </div>

    @php($bahasaLain = app()->isLocale('en') ? ['id', 'Ganti ke Bahasa Indonesia'] : ['en', 'Switch to English'])
    <form method="post" action="{{ route('bahasa') }}">
        @csrf
        <button class="ganti-bahasa" name="bahasa" value="{{ $bahasaLain[0] }}" title="{{ $bahasaLain[1] }}" aria-label="{{ $bahasaLain[1] }}">@include('kerangka.bendera', ['kode' => app()->getLocale()])</button>
    </form>
    <button type="button" class="ganti-tema" aria-label="{{ __('Ganti ke mode gelap') }}" data-terang="{{ __('Ganti ke mode terang') }}" data-gelap="{{ __('Ganti ke mode gelap') }}">
        <x-ikon nama="bulan" class="ikon-bulan" />
        <x-ikon nama="matahari" class="ikon-matahari" />
    </button>
    </div>

    @include('kerangka.pesan')
</body>
</html>
