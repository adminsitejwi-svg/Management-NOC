{{-- Kerangka layar penuh untuk halaman lihat dan editor: bar gelap di atas, diagram di bawahnya. --}}
@php($berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $t->nama }} - {{ __('Data Topologi') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}?v={{ filemtime(public_path('img/favicon.png')) }}">
    <link rel="stylesheet" href="{{ $berkas('css/topologi-layar.css') }}">
</head>
<body>
    @yield('isi')

    {{-- Ikon yang dipasang oleh skrip. --}}
    @foreach (['putar', 'awan-centang', 'ubah', 'segitiga', 'colok-putus', 'segar'] as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach
    @include('kerangka.halaman-terbuka')
    @include('kerangka.keluar-otomatis')
    @stack('skrip')
</body>
</html>
