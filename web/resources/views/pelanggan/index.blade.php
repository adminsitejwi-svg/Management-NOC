{{-- Data Pelanggan (Master Data): tampilannya sama dengan Downtime Retail, vendornya di navbar. --}}
@extends('insiden.kerangka', ['ikon' => 'orang'])

@section('judul', __('Data Pelanggan'))
@section('keterangan', __('Daftar vendor, CID, dan catatan pelanggan'))

@section('navbar')
    @include('insiden.navbar_vendor', ['rute' => 'pelanggan', 'semua' => __('Vendor')])
@endsection

@section('tombol')
    <a class="rak-biru" href="{{ route('pelanggan.tambah', array_filter(['vendor' => $vendor])) }}"><x-ikon nama="tambah" /> {{ __('Tambah Pelanggan') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => implode(' - ', array_filter([__('Data Pelanggan'), $vendor])),
        'kosong' => __('Belum ada data pelanggan.'),
        'alamat' => route('pelanggan'),
        'aksi' => ['ubah', 'hapus', 'lihat'],
        'berteks' => true,
        'kolom' => [__('Nama Vendor'), 'CID', 'Note'],
        'saring' => [], // vendor dipilih lewat navbar
        'lebar' => [0],
        'jenisKolom' => [2 => 'area'],
    ])
@endsection

@section('dialog')
    @include('insiden.dialog', ['sebutan' => __('Data Pelanggan')])
@endsection
