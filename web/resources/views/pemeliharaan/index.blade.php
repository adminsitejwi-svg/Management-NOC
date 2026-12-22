{{-- Daftar Jadwal Pemeliharaan. Kartu angka sekaligus saringan status; tabel, cari, dan ekspor dari js/sla.js. --}}
@extends('insiden.kerangka', ['ikon' => 'kalender-jam'])

@php
    use App\Http\Controllers\PemeliharaanController;
    use Illuminate\Support\Str;

    $kartuStatus = [
        'Scheduled' => ['ungu', 'kalender'],
        'In Progress' => ['kuning', 'jam'],
        'Completed' => ['hijau', 'centang-bulat'],
        'Delayed' => ['merah', 'seru'],
        'Cancelled' => ['abu', 'silang-bulat'],
    ];
    $persen = fn (int $n) => __(':n% dari total', ['n' => $jumlah[''] ? round($n / $jumlah[''] * 100) : 0]);
@endphp

@section('judul', __('Maintenance Schedule'))
@section('keterangan', __('Jadwal pemeliharaan perangkat jaringan beserta teknisi dan statusnya'))

@section('tombol')
    <a class="rak-biru" href="{{ route('pemeliharaan.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => __('Maintenance Schedule'),
        'alamat' => route('pemeliharaan'),
        'aksi' => ['lihat', 'ubah', 'hapus'],
        'kolom' => array_map(fn (string $k) => __($k), PemeliharaanController::KOLOM),
        'saring' => [1, 2, 8],
        'lebar' => [0, 3],
        'jenisKolom' => [1 => 'pilih', 2 => 'pilih', 8 => 'pilih', 9 => 'area', 10 => 'area'],
        'kartu' => [
            [route('pemeliharaan'), $tampil === '', 'biru', 'kalender-jam', __('Total Jadwal'), $jumlah[''], __('Data keseluruhan')],
            ...array_map(fn (string $s, array $k) => [route('pemeliharaan', ['tampil' => Str::slug($s)]), $tampil === Str::slug($s), $k[0], $k[1], $s, $jumlah[Str::slug($s)], $persen($jumlah[Str::slug($s)])], array_keys($kartuStatus), $kartuStatus),
        ],
    ])
@endsection

@section('dialog')
    <dialog class="rak-dialog is-detail" id="dialog-lihat" aria-labelledby="judul-lihat">
        <div class="rak-dialog-kepala">
            <h2 id="judul-lihat">{{ __('Lihat :x', ['x' => __('Maintenance Schedule')]) }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <dl class="rak-detail" id="isi-lihat"></dl>
        <div class="rak-dialog-aksi is-kanan"><button type="button" class="rak-abu" data-tutup>{{ __('Tutup') }}</button></div>
    </dialog>

    {{-- Tanpa hapus = pemberitahuan saja. --}}
    <dialog class="rak-dialog is-tanya" id="dialog-tanya" aria-labelledby="judul-tanya">
        <span class="rak-seru" aria-hidden="true">!</span>
        <h2 id="judul-tanya"></h2>
        <p></p>
        <form method="post">
            @csrf
            @method('delete')
            <div class="rak-dialog-aksi">
                <button class="rak-merah" data-ya>{{ __('Ya, Hapus!') }}</button>
                <button type="button" class="rak-abu" data-tutup autofocus></button>
            </div>
        </form>
    </dialog>
@endsection
