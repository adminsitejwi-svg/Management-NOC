{{-- Kerangka halaman HalamanDataController (Manajemen Perubahan): navbar di dalam halaman. $halaman = yang sedang dibuka, $rute = awalan nama rutenya. --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@prepend('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/sla.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
@endprepend

@section('isi')
    <nav class="nav-halaman" aria-label="{{ __($menu) }}">
        @foreach ($semua as $kunci => $x)
            <a href="{{ route($rute.'.halaman', $kunci) }}" @if ($halaman === $kunci) aria-current="page" @endif>{{ __($x['judul']) }}</a>
        @endforeach
    </nav>

    @yield('sla')
@endsection
