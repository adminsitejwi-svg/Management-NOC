{{-- Downtime All Customer > Retail dan Corporate, serta Monthly Report dan Weekly Report ($daftarVendor null = tanpa vendor). Tabelnya insiden/tabel (js/sla.js);
     judul tabelnya mengikuti gambar user "downtime all customer.jpg": Daftar Gangguan, periode, jumlah data, Using Backup bertingkat; Aksi sebelum Client atas permintaan user. --}}
@extends('insiden.kerangka', ['ikon' => $ikonHalaman])

@push('kepala')
    <script src="{{ asset('js/downtime.js').'?v='.filemtime(public_path('js/downtime.js')) }}" defer></script>
@endpush

@php
    // Kolom Vendor sesudah Client menggeser nomor kolom berikutnya.
    $geser = $daftarVendor ? 1 : 0;
@endphp

@section('judul', __($judul))
@section('keterangan', __($keterangan))

@section('tombol')
    @if (! $analitik) {{-- laporan bulanan dan mingguan punya menu sendiri --}}
        <a class="rak-polos rak-kembali" href="{{ route('kartu-downtime') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    @endif
    {{-- Jenis layanan dan pencarian yang sedang dipakai ditambahkan js/downtime.js saat ditekan. --}}
    @if ($analitik)
        <a class="rak-kuning" id="export-analitik" download href="{{ route("{$rute}.analitik", [$satuan => $dipilih]) }}"><x-ikon nama="unduh" /> Export PDF</a>
    @endif
    <a class="rak-biru" href="{{ route("{$rute}.tambah") }}"><x-ikon nama="tambah" /> {{ __('Tambah Gangguan') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => "{$judul} - {$periode}",
        'sebutan' => __('Data Gangguan'),
        'kosong' => __('Belum ada gangguan pada periode ini.'),
        'alamat' => route($rute),
        'aksi' => ['ubah', 'hapus', 'lihat'],
        'berteks' => true,
        'kop' => [__('Daftar Gangguan'), __('Periode :x', ['x' => $periode])],
        'sisipan' => 'downtime.periode',
        ...($analitik ? ['namaPdf' => __('Cetak Tabel (PDF)')] : []),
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
