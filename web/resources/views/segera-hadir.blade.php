@extends('layout')

@section('judul', __($menu['nama']))

@section('isi')
    <div class="segera">
        <span class="segera-ikon"><x-ikon :nama="$menu['ikon']" /></span>
        <p class="lencana lencana-waspada">{{ __('Coming soon') }}</p>
        <h1>{{ isset($menu['induk']) ? __($menu['induk']).' - '.__($menu['nama']) : __($menu['nama']) }}</h1>
        <p>{{ __($menu['keterangan'] ?? 'Halaman ini sedang disiapkan dan belum bisa dipakai.') }}</p>
        @if (auth()->user()->bisaMembuka(['slug' => 'dashboard']))
            <a class="tombol tombol-utama" href="{{ route('dashboard') }}">{{ __('Kembali ke Dashboard') }}</a>
        @endif
    </div>
@endsection
