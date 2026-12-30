{{-- Prosedur Operasional Standar: satu kartu per dokumen SOP. --}}
@extends('insiden.kerangka', ['ikon' => 'dokumen'])

@php
    $saya = auth()->user();
    // Sama dengan "Tata letak" di To-Do List, ditambah rak buku dan kartu.
    $tata = ['buku' => [__('Buku'), 'buku'], 'kartu' => [__('Kartu'), 'kisi'], 'list' => [__('List'), 'baris'], 'kanban' => ['Kanban', 'kanban'], 'kalender' => [__('Calendar'), 'kalender']];
@endphp

@section('judul', __('Standard Operating Procedures'))
@section('keterangan', __('SOP disusun per buku dan sub judul.'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/papan-tugas.css') }}?v={{ filemtime(public_path('css/papan-tugas.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sop.css') }}?v={{ filemtime(public_path('css/sop.css')) }}">
    <script src="{{ asset('js/sop.js') }}?v={{ filemtime(public_path('js/sop.js')) }}" defer></script>
@endpush

@section('tombol')
    @if ($dokumen->isNotEmpty())
        <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="sop-cari" autocomplete="off" placeholder="{{ __('Cari SOP...') }}" aria-label="{{ __('Cari SOP...') }}"></label>
        @include('sop.tampilan')
    @endif
    <a class="rak-biru" href="{{ route('sop.tambah') }}"><x-ikon nama="tambah" /> {{ __('Buat SOP') }}</a>
@endsection

@section('insiden')
    @if ($dokumen->isEmpty())
        <div class="rak-panel sop-kosong">
            <x-ikon nama="dokumen" />
            <h2>{{ __('Belum ada SOP') }}</h2>
            <p>{{ __('Tekan "Buat SOP", isi langkah-langkahnya, lalu tekan "Selesai, masukkan ke buku".') }}</p>
        </div>
    @endif
    <div class="tb sop-tb" id="sop-isi" data-kunci="sop.tata-buku.{{ $saya->id }}" data-bahasa="{{ app()->getLocale() === 'en' ? 'en-GB' : 'id-ID' }}" data-token="{{ csrf_token() }}"
        data-sesi="{{ __('Sesi login habis. Muat ulang halaman ini untuk login lagi.') }}" data-gagal="{{ __('Permintaan ditolak.') }}" data-putus="{{ __('Server tidak bisa dihubungi. Coba lagi.') }}">
    @includeWhen($dokumen->isNotEmpty(), 'sop.rak')
    <ul class="sop-kisi" id="sop-daftar" data-tata="kartu" hidden>
        @foreach ($dokumen as $d)
            {{-- Gambar langkah pertama yang ada jadi sampulnya; tanpa gambar, langkahnya yang ditampilkan lebih banyak. --}}
            @php $sampul = $d->langkah->first(fn ($l) => $l->gambar !== null)?->alamatGambar(); $muat = $sampul ? 3 : 6; @endphp
            <li class="sop-kartu" data-id="{{ $d->id }}" data-tanggal="{{ $d->created_at->timezone('Asia/Jakarta')->toDateString() }}" data-cari="{{ $d->teksCari() }}">
                @if ($sampul)<img class="sop-sampul" src="{{ $sampul }}" alt="" loading="lazy">@endif
                <div class="sop-lencana">
                    <span class="rak-lencana {{ $d->selesai_pada ? 'hijau' : 'kuning' }}">{{ $d->selesai_pada ? __('SOP selesai') : __('Draft') }}</span>
                    <small>{{ __(':n langkah', ['n' => $d->langkah->count()]) }}</small>
                </div>
                @if ($d->buku || $d->bab)<p class="sop-letak">{{ implode(' / ', array_filter([$d->buku, $d->bab])) }}</p>@endif
                <h2><a href="{{ $d->selesai_pada || ! $d->bisaDiubah($saya) ? route('sop.lihat', $d->id) : route('sop.edit', $d->id) }}">{{ $d->judul }}</a></h2>
                @if ($d->keterangan)<p class="sop-ringkas">{{ $d->keterangan }}</p>@endif
                <ol>
                    @foreach ($d->langkah->take($muat) as $l)
                        <li><b>{{ $loop->iteration }}</b><span>{{ $l->judul ?? ($l->isi ? Str::limit($l->isi, 80) : __('Gambar')) }}</span></li>
                    @endforeach
                </ol>
                @if ($d->langkah->count() > $muat)<p class="sop-sisa">{{ __('+ :n langkah lagi', ['n' => $d->langkah->count() - $muat]) }}</p>@endif
                <footer>
                    <span class="sop-inisial" aria-hidden="true">{{ Str::upper(Str::substr($d->pembuat?->name ?? '-', 0, 1)) }}</span>
                    <small><b>{{ $d->pembuat?->name ?? '-' }}</b>{{ $d->updated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</small>
                    @if ($d->bisaDiubah($saya))
                        <span class="rak-aksi">
                            <a href="{{ route('sop.edit', $d->id) }}" data-aksi="ubah" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}: {{ $d->judul }}"><x-ikon nama="sunting" /></a>
                            <button type="button" data-aksi="hapus" data-sop-hapus="{{ route('sop.hapus', $d->id) }}" data-nama="{{ $d->judul }}" title="{{ __('Hapus') }}" aria-label="{{ __('Hapus') }}: {{ $d->judul }}"><x-ikon nama="sampah" /></button>
                        </span>
                    @endif
                </footer>
            </li>
        @endforeach
    </ul>
    @includeWhen($dokumen->isNotEmpty(), 'sop.papan')
    </div>
    @if ($dokumen->isNotEmpty())
        <div class="tb sop-tb" data-tata="kalender" hidden>
            <div class="tb-kepala">
                <h2>{{ __('Tanggal SOP dibuat') }}</h2>
                <div class="tb-kanan">
                    <button type="button" class="tb-tombol" data-bulan="0">{{ __('Today') }}</button>
                    <button type="button" class="tb-bulat" data-bulan="-1" title="{{ __('Previous') }}" aria-label="{{ __('Previous') }}"><x-ikon nama="kiri" /></button>
                    <strong aria-live="polite"></strong>
                    <button type="button" class="tb-bulat" data-bulan="1" title="{{ __('Next') }}" aria-label="{{ __('Next') }}"><x-ikon nama="kanan" /></button>
                </div>
            </div>
            <div class="tb-kalender" id="sop-kalender"></div>
        </div>
    @endif
    <p class="sop-kosong" id="sop-tak-cocok" role="status" hidden>{{ __('Tidak ada SOP yang cocok.') }}</p>
@endsection

@section('dialog')
    @include('sop.hapus')
    @include('sop.tata')
    <div class="tb-panel tb-warna" id="sop-panel-menu" role="menu" aria-label="{{ __('Menu') }}" hidden>
        <a class="tb-butir" role="menuitem" data-buka="lihat"><x-ikon nama="mata" /><span>{{ __('Lihat') }}</span></a>
        <a class="tb-butir" role="menuitem" data-buka="edit"><x-ikon nama="ubah" /><span>{{ __('Edit') }}</span></a>
        <button type="button" class="tb-butir" role="menuitem" data-sop-hapus><x-ikon nama="sampah" /><span>{{ __('Hapus') }}</span></button>
    </div>
@endsection
