{{-- Kerangka halaman Manajemen SLA: navbar di dalam halaman, gayanya sama dengan Infrastructure. $halaman = halaman yang sedang dibuka. --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@prepend('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/sla.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
@endprepend

@section('isi')
    <nav class="nav-halaman" aria-label="{{ __('SLA Management') }}">
        @foreach (App\Services\Sla\Halaman::semua() as $kunci => $x)
            <a href="{{ route('sla.halaman', $kunci) }}" @if ($halaman === $kunci) aria-current="page" @endif>{{ __($x['judul']) }}</a>
        @endforeach
    </nav>

    @yield('sla')
@endsection
