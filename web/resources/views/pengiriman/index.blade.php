{{-- Daftar Pengiriman Perangkat. Kartu angka sekaligus saringan status; tabel, cari, dan ekspor dari js/sla.js. --}}
@extends('insiden.kerangka', ['ikon' => 'truk'])

@php
    use App\Http\Controllers\PengirimanController;
    use Illuminate\Support\Str;

    $kartuStatus = [
        'Proses' => ['kuning', 'jam'],
        'Diterima' => ['hijau', 'centang-bulat'],
        'Pending' => ['merah', 'seru'],
    ];
    $persen = fn (int $n) => __(':n% dari total', ['n' => $jumlah[''] ? round($n / $jumlah[''] * 100) : 0]);
@endphp

@section('judul', __('Device Delivery'))
@section('keterangan', __('Catatan pengiriman perangkat beserta status dan buktinya'))

@section('tombol')
    <a class="rak-biru" href="{{ route('pengiriman.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => __('Device Delivery'),
        'alamat' => route('pengiriman'),
        'aksi' => ['lihat', 'ubah', 'hapus'],
        'kolom' => array_map(fn (string $k) => __($k), PengirimanController::KOLOM),
        'saring' => [6, 7, 8],
        'jenisKolom' => [9 => 'area'],
        'lebar' => [],
        'kartu' => [
            [route('pengiriman'), $tampil === '', 'biru', 'truk', __('Total Pengiriman'), $jumlah[''], __('Data keseluruhan')],
            ...array_map(fn (string $s, array $k) => [route('pengiriman', ['tampil' => Str::slug($s)]), $tampil === Str::slug($s), $k[0], $k[1], __($s), $jumlah[Str::slug($s)], $persen($jumlah[Str::slug($s)])], array_keys($kartuStatus), $kartuStatus),
        ],
    ])
@endsection

@section('dialog')
    <dialog class="rak-dialog is-detail" id="dialog-lihat" aria-labelledby="judul-lihat">
        <div class="rak-dialog-kepala">
            <h2 id="judul-lihat">{{ __('Lihat :x', ['x' => __('Device Delivery')]) }}</h2>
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
