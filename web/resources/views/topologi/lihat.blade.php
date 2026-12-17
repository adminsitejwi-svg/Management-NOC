@extends('topologi.layar')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $adaXml = trim((string) $t->xml) !== '';
    $adaGambar = $t->adaGambar();
    $info = __($t->updated_by ? 'Diperbarui :waktu oleh :nama' : 'Diperbarui :waktu', ['waktu' => $t->waktu(), 'nama' => $t->updated_by])
        .($t->keterangan ? ' · '.$t->keterangan : '');
@endphp

@section('isi')
    <header class="bar">
        <a href="{{ route('topologi') }}" class="tb" aria-label="{{ __('Data Topologi') }}"><x-ikon nama="panah-kiri" /> <span>{{ __('Data Topologi') }}</span></a>
        <div class="nama nama-dua" title="{{ $t->nama }} - {{ $info }}">
            <h1><x-ikon nama="mata" /> <span>{{ $t->nama }}</span></h1>
            <small>{{ $info }}</small>
        </div>
        @if ($adaXml && $adaGambar)
            <div class="mode" role="group" aria-label="{{ __('Mode tampilan') }}">
                <button type="button" data-mode="interaktif" aria-pressed="true" title="{{ __('Zoom, geser, pilih halaman & layer') }}"><x-ikon nama="jari" /> <span>{{ __('Interaktif') }}</span></button>
                <button type="button" data-mode="gambar" aria-pressed="false" title="{{ __('Tampilkan gambar PNG') }}"><x-ikon nama="gambar" /> <span>{{ __('Gambar') }}</span></button>
            </div>
        @endif
        <button type="button" class="tb" id="layar-penuh" title="{{ __('Layar Penuh') }}"><x-ikon nama="layar-penuh" /> <span>{{ __('Layar Penuh') }}</span></button>
        @if ($adaGambar)
            @php($ext = $t->ekstensiGambar())
            <a href="{{ route('topologi.unduh', $t) }}" class="tb" title="{{ __('Unduh :ext', ['ext' => $ext]) }}"><x-ikon nama="unduh" /> <span>{{ $ext }}</span></a>
        @endif
        <a href="{{ route('topologi.editor', $t) }}" class="tb tb-utama" title="{{ __('Edit di draw.io') }}"><x-ikon nama="sunting" /> <span>Edit</span></a>
    </header>

    <main class="panggung">
        @if (! $adaXml && ! $adaGambar)
            <div class="kosong">
                <x-ikon nama="topologi" />
                <h2>{{ __('Topologi ini belum digambar') }}</h2>
                <p>{{ __('Klik tombol Edit untuk mulai menggambar di draw.io.') }}</p>
            </div>
        @else
            <div id="viewer"></div>
            <div id="gambar" hidden>@if ($adaGambar)<img src="{{ $t->alamatGambar() }}" alt="{{ $t->nama }}" draggable="false">@endif</div>
            <div class="zoom" id="zoom" hidden>
                <button type="button" data-z="-1" title="{{ __('Perkecil') }}"><x-ikon nama="kurang" /></button>
                <span>100%</span>
                <button type="button" data-z="1" title="{{ __('Perbesar') }}"><x-ikon nama="tambah" /></button>
                <button type="button" data-z="0" title="{{ __('Pas layar') }}"><x-ikon nama="pas-layar" /></button>
            </div>
            <div class="petunjuk" id="petunjuk" data-interaktif="{{ __('Tombol di pojok kiri atas: zoom, halaman & layer · tarik untuk menggeser') }}" data-gambar="{{ __('Scroll + Ctrl / tombol di pojok kanan bawah untuk zoom · tarik untuk menggeser') }}"></div>
            <div class="kosong" id="gagal" hidden>
                <x-ikon nama="segitiga" />
                <h2>{{ __('Topologi tidak bisa ditampilkan') }}</h2>
                <p>{{ __('Buka lewat tombol Edit, lalu simpan ulang supaya gambarnya dibuat lagi.') }}</p>
            </div>
        @endif
    </main>
@endsection

@push('skrip')
    @if ($adaXml || $adaGambar)
        <script type="application/json" id="xml">{!! json_encode((string) $t->xml, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        {{-- Viewer draw.io dari server sendiri (public/drawio), tidak butuh internet. --}}
        <script>window.DRAWIO_BASE_URL = @json(asset('drawio'));</script>
        @if ($adaXml)<script src="{{ asset('drawio/js/viewer-static.min.js') }}"></script>@endif
    @endif
    <script src="{{ $berkas('js/topologi-lihat.js') }}"></script>
@endpush
