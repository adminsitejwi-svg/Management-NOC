{{-- Kerangka halaman Infrastructure: navbar di dalam halaman, gayanya sama dengan Network Monitoring. $halaman = nama rute yang sedang dibuka. --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@prepend('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pemantauan.css') }}">
@endprepend

@section('isi')
    <nav class="nav-halaman" aria-label="{{ __('Infrastructure') }}">
        {{-- Halaman lain di menu ini ditambahkan di sini. --}}
        @foreach (['infrastruktur' => 'Data Rak DC', 'infrastruktur.interkoneksi' => 'Data Center & Interkoneksi'] as $rute => $nama)
            <a href="{{ route($rute) }}" @if ($halaman === $rute) aria-current="page" @endif>{{ $nama }}</a>
        @endforeach
    </nav>
    <x-sinkron />

    @yield('infrastruktur')
@endsection
