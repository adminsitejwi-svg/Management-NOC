{{-- Surat Incident Report; tampilannya sama dengan PDF-nya. --}}
@extends('insiden.kerangka', ['ikon' => 'dokumen'])

@section('judul', __('Lihat :x', ['x' => 'Incident Report']))
@section('keterangan', $l->nomor)

@section('tombol')
    <a class="rak-abu" href="{{ route('insiden') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-kuning" href="{{ route('insiden.edit', $l) }}"><x-ikon nama="sunting" /> {{ __('Edit') }}</a>
    <a class="rak-biru" href="{{ route('insiden.pdf', $l) }}" target="_blank" rel="noopener"><x-ikon nama="dokumen" /> {{ __('Cetak / PDF') }}</a>
@endsection

@section('insiden')
    <div class="insiden-kertas" tabindex="0" role="region" aria-label="Incident Report {{ $l->pelanggan }}">{!! $surat !!}</div>
@endsection
