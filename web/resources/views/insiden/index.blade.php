{{-- Daftar Incident Report. --}}
@extends('insiden.kerangka')

@section('judul', __('Incident Management'))
@section('keterangan', __('Laporan insiden pelanggan beserta kronologi penanganannya'))

@section('tombol')
    <a class="rak-biru" href="{{ route('insiden.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah') }}</a>
@endsection

@section('insiden')
    @include('insiden.tabel', [
        'judulTabel' => 'Incident Report',
        'alamat' => route('insiden'),
        'aksi' => ['buka', 'ubah', 'hapus'],
        'kolom' => [__('ID Report'), __('Nama Pelanggan'), __('Perusahaan'), __('Report Pertama'), __('Report Terakhir'), __('Jumlah Kronologi'), __('Nama Head Of NOC'), __('Status')],
        'saring' => [2, 7],
        'lebar' => [1],
        'kartu' => [
            [route('insiden'), $tampil === '', 'biru', 'dokumen', __('Total Incident Report'), $jumlah[''], __('Data keseluruhan')],
            [route('insiden', ['tampil' => 'resolved']), $tampil === 'resolved', 'hijau', 'centang-bulat', __('Resolved'), $jumlah['resolved'], __(':n% dari total', ['n' => $jumlah[''] ? round($jumlah['resolved'] / $jumlah[''] * 100) : 0])],
        ],
    ])
@endsection

@section('dialog')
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
