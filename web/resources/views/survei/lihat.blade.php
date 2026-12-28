{{-- Dokumen Survey Report / Installation Report; tampilannya sama dengan PDF-nya. --}}
@extends('insiden.kerangka', ['ikon' => 'dokumen'])

@section('judul', __('Lihat :x', ['x' => $s::NAMA]))
@section('keterangan', $s->nomor())

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
@endpush

@section('tombol')
    <a class="rak-abu" href="{{ route($s::RUTE) }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-kuning" href="{{ route($s::RUTE.'.edit', $s) }}"><x-ikon nama="sunting" /> {{ __('Edit') }}</a>
    <a class="rak-biru" href="{{ route($s::RUTE.'.pdf', $s) }}" target="_blank" rel="noopener"><x-ikon nama="dokumen" /> {{ __('Cetak / PDF') }}</a>
@endsection

@section('insiden')
    {{-- Shadow DOM: gaya tabel situs tidak ikut masuk, jadi tampilannya sama dengan PDF-nya. --}}
    <div class="insiden-kertas survei-kertas" tabindex="0" role="region" aria-label="{{ $s::NAMA }} {{ $s->nomor() }}">
        <template shadowrootmode="open">
            <style>
                :host { color: #000; line-height: normal; }
                .srd-kertas { position: relative; box-sizing: border-box; width: 210mm; min-height: 297mm; margin: 0 auto 24px; padding: {{ $s::MARGIN }}; overflow: hidden; background: #fff; box-shadow: 0 6px 24px rgb(31 42 68 / .14); }
                .srd-kertas:last-of-type { margin-bottom: 0; }
            </style>
            {!! $dokumen !!}
        </template>
    </div>
@endsection
