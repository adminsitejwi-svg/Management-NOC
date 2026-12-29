{{-- Kerangka halaman Manajemen Insiden; tampilannya memakai gaya halaman SLA. --}}
@extends('layout')

@prepend('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/sla.css', 'css/insiden.css'] as $f)<link rel="stylesheet" href="{{ asset($f).'?v='.filemtime(public_path($f)) }}">@endforeach
@endprepend

@section('isi')
    @yield('navbar')

    <div class="rak-dc sla insiden">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon :nama="$ikon ?? 'segitiga'" /></span>
            <div>
                <h1>@yield('judul')</h1>
                @hasSection('keterangan')<p>@yield('keterangan')</p>@endif
            </div>
            @yield('tombol')
        </div>

        @yield('insiden')
    </div>

    @yield('dialog')
@endsection
