{{-- Export PDF laporan history sensor: halaman cetak, disimpan sebagai PDF dari dialog cetak browser. Selalu terang. --}}
@php $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}?v={{ filemtime(public_path('img/favicon.png')) }}">
    <title>{{ __('Laporan Monitoring Jaringan') }} - {{ $device['hostname'] }} - {{ $sensor }}</title>
    <link rel="stylesheet" href="{{ $berkas('css/laporan-sensor.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/cetak-laporan.css') }}">
    <script src="{{ $berkas('js/grafik-garis.js') }}" defer></script>
    <script src="{{ $berkas('js/laporan-sensor.js') }}" defer></script>
    <script src="{{ $berkas('js/cetak-laporan.js') }}" defer></script>
</head>
<body>
    <div class="report">
        <div class="actions"><button type="button" id="cetak">{{ __('Cetak / Simpan PDF') }}</button></div>

        <div class="header" style="--kop:{{ $warna }}">
            <div class="brand">
                <img src="{{ $berkas("logo/perusahaan/{$slug}.png") }}" alt="">
                <div>
                    <div class="brand-teks">{{ $perusahaan }}</div>
                    <div class="subtitle">NETWORK MANAGEMENT SYSTEM</div>
                </div>
            </div>
            <div class="header-kanan"><strong>NETWORK PERFORMANCE REPORT</strong><br>{{ __('Dibuat') }}: {{ $dibuat }}<br>{{ __('Oleh') }}: {{ $oleh }}</div>
        </div>

        <h1>{{ __('Laporan Monitoring Jaringan') }}</h1>
        <div class="meta">{{ __('Laporan performa perangkat berdasarkan data pemantauan Management NOC.') }}</div>

        <div class="isi">@include('pemantauan._laporan_sensor')</div>

        <div class="footer"><span>NMS · {{ $perusahaan }}</span><span>Confidential - Internal Network Report</span></div>
    </div>
    <script type="application/json" id="data-laporan">{!! json_encode($laporan, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    @include('kerangka.halaman-terbuka')
    @include('kerangka.keluar-otomatis')
</body>
</html>
