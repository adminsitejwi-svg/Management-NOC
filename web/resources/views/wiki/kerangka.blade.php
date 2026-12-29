{{-- Bingkai Wiki JWI dan Link GDOC: gaya umum portal (tombol, kartu, ikon, dialog) di dalam tampilan aplikasi ini. --}}
@extends('layout')

@push('kepala')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
    @foreach (['wiki-rfo', 'wiki-isi', 'wiki'] as $f)
        <link rel="stylesheet" href="{{ asset("css/{$f}.css") }}?v={{ filemtime(public_path("css/{$f}.css")) }}">
    @endforeach
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
    <script src="{{ asset('js/wiki.js') }}?v={{ filemtime(public_path('js/wiki.js')) }}" defer></script>
@endpush
