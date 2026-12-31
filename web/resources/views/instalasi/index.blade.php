{{-- Daftar Installation Report, sama dengan halaman InstallationReport di portal dev.jwi.id. --}}
@extends('insiden.kerangka', ['ikon' => 'colok'])

@php
    $kini = ['bulan-ini' => __('Bulan Ini')][$tampil] ?? null;
@endphp

@section('judul', 'Installation Report')
@section('keterangan', $kini ? __('Menampilkan: :x (:n data)', ['x' => $kini, 'n' => $baris->count()]) : __('Laporan hasil instalasi pelanggan'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
@endpush

@section('tombol')
    <a class="rak-polos rak-kembali" href="{{ route('kartu-laporan-teknis') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-biru" href="{{ route('instalasi.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah Instalasi') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => 'Installation Report',
        'alamat' => route('instalasi'),
        'aksi' => ['buka', 'ubah', 'hapus'],
        'kolom' => ['Installation ID', __('Perusahaan'), __('Nama Pelanggan'), __('Tipe Bisnis'), __('Tanggal Pelaksanaan'), __('Pelaksana'), __('Jenis Layanan'), __('Layanan'), __('Alamat'), __('Foto')],
        'saring' => [1, 6],
        'lebar' => [1, 2, 7, 8],
        'kartu' => [
            [route('instalasi'), $tampil === '', 'biru', 'dokumen', __('Total Instalasi'), $jumlah[''], __('Data keseluruhan')],
            [route('instalasi', ['tampil' => 'bulan-ini']), $tampil === 'bulan-ini', 'hijau', 'kalender', __('Bulan Ini'), $jumlah['bulan-ini'], __('Instalasi dilaksanakan bulan ini')],
        ],
    ])
@endsection

@section('dialog')
    @include('survei.hapus')
@endsection
