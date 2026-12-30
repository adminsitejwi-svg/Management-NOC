{{-- Satu SOP: setiap langkah jadi satu kartu bernomor. --}}
@extends('insiden.kerangka', ['ikon' => 'dokumen'])

@php
    // Sama dengan halaman daftarnya, tanpa Kalender karena langkah tidak punya tanggal.
    $tata = ['kartu' => [__('Kartu'), 'kisi'], 'list' => [__('List'), 'baris'], 'kanban' => ['Kanban', 'kanban']];
@endphp

@section('judul', $sop->judul)
@section('keterangan', __(':n langkah', ['n' => $sop->langkah->count()]).' · '.($sop->pembuat?->name ?? '-').' · '.$sop->updated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/papan-tugas.css') }}?v={{ filemtime(public_path('css/papan-tugas.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sop.css') }}?v={{ filemtime(public_path('css/sop.css')) }}">
    <script src="{{ asset('js/sop.js') }}?v={{ filemtime(public_path('js/sop.js')) }}" defer></script>
@endpush

@section('tombol')
    @unless ($sop->selesai_pada)<span class="rak-lencana kuning">{{ __('Draft') }}</span>@endunless
    @if ($sop->langkah->isNotEmpty()) @include('sop.tampilan') @endif
    <a class="rak-polos" href="{{ route('sop') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    @if ($sop->bisaDiubah(auth()->user()))
        <a class="rak-biru" href="{{ route('sop.edit', $sop->id) }}"><x-ikon nama="sunting" /> {{ __('Edit') }}</a>
        <button type="button" class="rak-polos sop-merah" data-sop-hapus="{{ route('sop.hapus', $sop->id) }}" data-nama="{{ $sop->judul }}"><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
    @endif
@endsection

@section('insiden')
    <p class="sop-letak"><x-ikon nama="buku" /> <a href="{{ route('sop.buku', ['judul' => $sop->buku]) }}#sop-{{ $sop->id }}">{{ $sop->buku ?? __('SOP lainnya') }}</a>@if ($sop->bab) / {{ $sop->bab }}@endif</p>
    @if ($sop->keterangan)<div class="rak-panel sop-keterangan"><h2>{{ __('Tujuan SOP') }}</h2><p>{{ $sop->keterangan }}</p></div>@endif
    <ol class="sop-kisi is-langkah" id="sop-kartu-langkah" data-kunci="sop.tata-langkah.{{ auth()->id() }}">
        @foreach ($sop->langkah as $l)
            <li class="sop-kartu" id="langkah-{{ $loop->iteration }}">
                <div class="sop-nomor"><b>{{ $loop->iteration }}</b><h2>{{ $l->judul ?? __('Langkah SOP :n', ['n' => $loop->iteration]) }}</h2></div>
                @if ($l->isi)<p class="sop-isi">{{ $l->isi }}</p>@endif
                @if ($l->gambar)
                    <a class="sop-gambar" href="{{ $l->alamatGambar() }}" target="_blank" rel="noopener" title="{{ __('Buka gambar') }}"><img src="{{ $l->alamatGambar() }}" alt="{{ __('Gambar langkah :n', ['n' => $loop->iteration]) }}" loading="lazy"></a>
                @endif
            </li>
        @endforeach
    </ol>
@endsection

@section('dialog')
    @include('sop.hapus')
    @include('sop.tata')
@endsection
