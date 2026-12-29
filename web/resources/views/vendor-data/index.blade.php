{{-- Data Vendor (Master Data): tampilannya sama dengan Downtime Retail. --}}
@extends('insiden.kerangka', ['ikon' => 'gedung'])

@section('judul', __('Data Vendor'))
@section('keterangan', __('Daftar vendor, CID, dan catatannya'))

@section('tombol')
    <a class="rak-biru" href="{{ route('vendor.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah Vendor') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => __('Data Vendor'),
        'kosong' => __('Belum ada data vendor.'),
        'alamat' => route('vendor'),
        'aksi' => ['ubah', 'hapus', 'lihat'],
        'berteks' => true,
        'kolom' => [__('Nama Vendor'), 'CID', 'Note'],
        'saring' => [],
        'lebar' => [0],
        'jenisKolom' => [2 => 'area'],
    ])
@endsection

@section('dialog')
    @include('insiden.dialog', ['sebutan' => __('Data Vendor')])
@endsection
