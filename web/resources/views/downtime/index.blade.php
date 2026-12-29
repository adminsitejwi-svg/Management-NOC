{{-- Downtime All Customer > Retail dan Corporate ($daftarVendor null = tanpa vendor). Tabelnya insiden/tabel (js/sla.js);
     judul tabelnya mengikuti gambar user "downtime all customer.jpg": Daftar Gangguan, periode, jumlah data, Using Backup bertingkat; Aksi sebelum Client atas permintaan user. --}}
@extends('insiden.kerangka', ['ikon' => 'jam'])

@push('kepala')
    <script src="{{ asset('js/downtime.js').'?v='.filemtime(public_path('js/downtime.js')) }}" defer></script>
@endpush

@php
    $judul = 'Downtime '.ucfirst($segmen);
    // Kolom Vendor sesudah Client menggeser nomor kolom berikutnya.
    $geser = $daftarVendor ? 1 : 0;
@endphp

@section('judul', __($judul))
@section('keterangan', __($daftarVendor
    ? 'Rekap gangguan pelanggan corporate per vendor dan bulan: durasi, problem, action, solver, dan pemakaian backup'
    : 'Rekap gangguan pelanggan retail per bulan: durasi, problem, action, solver, dan pemakaian backup'))

{{-- Tanpa tautan "semua vendor" (permintaan user); semuanya tampil saat halaman dibuka dari sidebar. --}}
@if ($daftarVendor?->isNotEmpty())
    @section('navbar')
        @include('insiden.navbar_vendor', ['bawa' => ['bulan' => request()->query('bulan') === null ? null : $bulan]])
    @endsection
@endif

@section('tombol')
    <a class="rak-biru" href="{{ route("{$rute}.tambah", array_filter(['vendor' => $vendor])) }}"><x-ikon nama="tambah" /> {{ __('Tambah Gangguan') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => implode(' - ', array_filter([$judul, $vendor, $periode])),
        'sebutan' => __('Data Gangguan'),
        'kosong' => __('Belum ada gangguan pada periode ini.'),
        'alamat' => route($rute),
        'aksi' => ['ubah', 'hapus', 'lihat'],
        'berteks' => true,
        'kop' => [__('Daftar Gangguan'), __('Periode :x', ['x' => $periode])],
        'sisipan' => 'downtime.bulan',
        'kolom' => ['Client', ...($daftarVendor ? ['Vendor'] : []), 'Start Time', 'Finish Time', 'Duration Hour', 'Duration Minute', __('Jenis Layanan'), 'Problem', 'Action', 'Note', 'Solver', 'Using Backup Start', 'Using Backup Finish', 'Using Backup Duration'],
        'grup' => [10 + $geser => ['Using Backup', 'Start'], 11 + $geser => ['Using Backup', 'Finish'], 12 + $geser => ['Using Backup', 'Duration']],
        'saring' => [5 + $geser],
        'lebar' => [0, 5 + $geser, 9 + $geser],
        'jenisKolom' => array_fill(6 + $geser, 3, 'area'),
    ])
@endsection

@section('dialog')
    @include('insiden.dialog', ['sebutan' => __('Data Gangguan')])
@endsection
