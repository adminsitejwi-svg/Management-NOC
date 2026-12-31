{{-- Daftar Survey Report, sama dengan halaman SurveyReport di portal dev.jwi.id. --}}
@extends('insiden.kerangka', ['ikon' => 'cari'])

@php
    $kini = ['bulan-ini' => __('Bulan Ini')][$tampil] ?? null;
@endphp

@section('judul', 'Survey Report')
@section('keterangan', $kini ? __('Menampilkan: :x (:n data)', ['x' => $kini, 'n' => $baris->count()]) : __('Laporan hasil survey lokasi calon pelanggan'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
@endpush

@section('tombol')
    <a class="rak-polos rak-kembali" href="{{ route('kartu-laporan-teknis') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-biru" href="{{ route('survei.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah Survey') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => 'Survey Report',
        'alamat' => route('survei'),
        'aksi' => ['buka', 'ubah', 'hapus'],
        'kolom' => ['Survey ID', __('Perusahaan'), __('Nama Calon Pelanggan'), __('Tipe Bisnis'), __('Tanggal Pelaksanaan'), __('Dilaksanakan Oleh'), __('Jenis Survey'), __('Layanan'), __('Alamat'), __('Foto')],
        'saring' => [1, 6],
        'lebar' => [1, 2, 7, 8],
        'kartu' => [
            [route('survei'), $tampil === '', 'biru', 'dokumen', __('Total Survey'), $jumlah[''], __('Data keseluruhan')],
            [route('survei', ['tampil' => 'bulan-ini']), $tampil === 'bulan-ini', 'hijau', 'kalender', __('Bulan Ini'), $jumlah['bulan-ini'], __('Survey dilaksanakan bulan ini')],
        ],
    ])
@endsection

@section('dialog')
    @include('survei.hapus')
@endsection
