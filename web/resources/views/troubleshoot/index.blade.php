{{-- Daftar Troubleshoot Report, sama dengan halaman TroubleshootReport di portal dev.jwi.id. --}}
@extends('insiden.kerangka', ['ikon' => 'segitiga'])

@php
    $kini = ['bulan-ini' => __('Bulan Ini')][$tampil] ?? null;
@endphp

@section('judul', 'Troubleshoot Report')
@section('keterangan', $kini ? __('Menampilkan: :x (:n data)', ['x' => $kini, 'n' => $baris->count()]) : __('Laporan penanganan gangguan / troubleshoot pelanggan'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
@endpush

@section('tombol')
    <a class="rak-polos rak-kembali" href="{{ route('kartu-laporan-teknis') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-biru" href="{{ route('troubleshoot.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah Troubleshoot') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => 'Troubleshoot Report',
        'alamat' => route('troubleshoot'),
        'aksi' => ['buka', 'ubah', 'hapus'],
        'kolom' => ['Troubleshoot ID', __('Perusahaan'), __('Nama Pelanggan'), __('Tipe Bisnis'), __('Tanggal Pelaksanaan'), __('Pelaksana'), __('Jenis Layanan'), 'Trouble', __('Alamat'), __('Foto')],
        'saring' => [1, 6],
        'lebar' => [1, 2, 7, 8],
        'kartu' => [
            [route('troubleshoot'), $tampil === '', 'biru', 'dokumen', __('Total Troubleshoot'), $jumlah[''], __('Data keseluruhan')],
            [route('troubleshoot', ['tampil' => 'bulan-ini']), $tampil === 'bulan-ini', 'hijau', 'kalender', __('Bulan Ini'), $jumlah['bulan-ini'], __('Troubleshoot dilaksanakan bulan ini')],
        ],
    ])
@endsection

@section('dialog')
    @include('survei.hapus')
@endsection
