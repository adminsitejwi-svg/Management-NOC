{{-- Kerangka halaman Infrastructure. Pindah halaman lewat sub menu Infrastructure di sidebar. --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@prepend('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pemantauan.css') }}">
@endprepend

@section('isi')
    <x-sinkron />

    @yield('infrastruktur')
@endsection
