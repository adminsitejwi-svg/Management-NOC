{{-- Daftar Daily Report. Tabel dari js/sla.js; Excel-nya satu berkas per laporan, sama dengan "Daily Report Fahri 09 Maret 2026.xlsx". --}}
@extends('insiden.kerangka', ['ikon' => 'dokumen'])

@php
    $l = App\Models\DailyReport::LABEL;
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/harian.css').'?v='.filemtime(public_path('css/harian.css')) }}">
@endpush

@section('judul', __('Daily Report'))
@section('keterangan', __('Laporan kegiatan harian karyawan beserta lampiran monitoringnya'))

@section('tombol')
    <a class="rak-biru" href="{{ route('daily-report.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah Laporan') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => 'Daily Report',
        'alamat' => route('daily-report'),
        'aksi' => ['buka', 'ubah', 'hapus', 'excel'],
        'berteks' => true,
        'menuEkspor' => false,
        'kosong' => __('Belum ada Daily Report.'),
        'sisipan' => 'harian.bulan',
        'kolom' => [$l['tanggal'], $l['nama'], $l['departemen'], $l['jabatan'], $l['manager'], $l['shift_mulai'], $l['shift_selesai'], 'Total Hours', $l['lokasi'], $l['kegiatan'], __('Lampiran')],
        'saring' => [1],
        'lebar' => [],
    ])
@endsection

@section('dialog')
    @include('insiden.dialog', ['sebutan' => 'Daily Report'])
@endsection
