{{-- Data Teknis: kartu menu di atas latar bintang, mengikuti public/halaman/halamann data teknis.jpg. Warnanya mengikuti tema. --}}
@extends('layout')

@section('judul', __('Data Teknis'))

@php
    // Setelah halamannya jadi, tambahkan 'route' => 'nama.route': kartunya bisa ditekan dan tulisannya menjadi Aktif.
    $kartu = [
        ['nama' => 'NetMon', 'ikon' => 'aktivitas', 'warna' => 'hijau'],
        ['nama' => 'Data IP Address', 'ikon' => 'bola', 'warna' => 'biru'],
        ['nama' => 'Data VLAN', 'ikon' => 'jaringan', 'warna' => 'toska'],
        ['nama' => 'FTP Client', 'ikon' => 'server', 'warna' => 'ungu'],
        ['nama' => 'Data Topologi', 'ikon' => 'topologi', 'warna' => 'kuning'],
    ];
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/data-teknis.css') }}?v={{ filemtime(public_path('css/data-teknis.css')) }}">
    <script src="{{ asset('js/data-teknis.js') }}?v={{ filemtime(public_path('js/data-teknis.js')) }}" defer></script>
@endpush

@section('isi')
    <div class="dt">
        <canvas id="dt-bintang" aria-hidden="true"></canvas>
        <h1 class="tersembunyi">{{ __('Data Teknis') }}</h1>
        <ul class="dt-kartu">
            @foreach ($kartu as $k)
                @php $tag = isset($k['route']) ? 'a' : 'div'; @endphp
                <li>
                    <{{ $tag }} class="dt-satu dt-{{ $k['warna'] }}" @isset($k['route']) href="{{ route($k['route']) }}" @endisset>
                        <span class="dt-ikon"><x-ikon :nama="$k['ikon']" /></span>
                        <strong>{{ __($k['nama']) }}</strong>
                        <span class="dt-status{{ isset($k['route']) ? ' is-aktif' : '' }}">{{ isset($k['route']) ? __('Aktif') : __('Coming soon') }}</span>
                    </{{ $tag }}>
                </li>
            @endforeach
        </ul>
    </div>
@endsection
