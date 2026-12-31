{{-- Daftar Preventive Maintenance, sama dengan halaman PreventiveMaintenance di portal dev.jwi.id. --}}
@extends('insiden.kerangka', ['ikon' => 'gigi'])

@php
    $kini = ['bulan-ini' => __('Bulan Ini')][$tampil] ?? null;
@endphp

@section('judul', 'Preventive Maintenance')
@section('keterangan', $kini ? __('Menampilkan: :x (:n data)', ['x' => $kini, 'n' => $baris->count()]) : __('Laporan preventive maintenance perangkat pelanggan'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
@endpush

@section('tombol')
    <a class="rak-polos rak-kembali" href="{{ route('kartu-laporan-teknis') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-biru" href="{{ route('preventif.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah Maintenance') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => 'Preventive Maintenance',
        'alamat' => route('preventif'),
        'aksi' => ['buka', 'ubah', 'hapus'],
        'kolom' => ['PM ID', __('Perusahaan'), __('Nama Pelanggan'), __('Tipe Bisnis'), __('Tanggal Pelaksanaan'), __('Pelaksana'), __('Jenis Layanan'), __('Layanan'), __('Alamat'), __('Foto')],
        'saring' => [1, 6],
        'lebar' => [1, 2, 7, 8],
        'kartu' => [
            [route('preventif'), $tampil === '', 'biru', 'dokumen', __('Total Maintenance'), $jumlah[''], __('Data keseluruhan')],
            [route('preventif', ['tampil' => 'bulan-ini']), $tampil === 'bulan-ini', 'hijau', 'kalender', __('Bulan Ini'), $jumlah['bulan-ini'], __('Maintenance dilaksanakan bulan ini')],
        ],
    ])
@endsection

@section('dialog')
    @include('survei.hapus')
@endsection
