@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $kata = ['Akses Router', 'Akses Cloud', 'Akses Switch', 'IP', 'User & Pass', 'Username', 'Password', 'Port', 'Port SSH', 'Port Telnet', 'Keterangan', 'Edit', 'Hapus', 'Batal edit',
        ':nama baris :no', 'Tidak bisa dibuka', 'Tidak ada data yang cocok.', 'Tampilkan Password', 'Sembunyikan Password', ':n baris belum disimpan', ':n data',
        'Klik Edit untuk mengubah baris ini', 'Data Masih Terkunci', 'Baris :no sudah tersimpan. Klik Edit di baris itu dulu, atau tempel di baris kosong.',
        'Sesi login habis. Muat ulang halaman ini untuk login lagi.', 'Permintaan ditolak.', 'Server tidak bisa dihubungi. Coba lagi.', 'Berhasil', 'Tutup pesan',
        'Data Belum Bisa Disimpan', 'Baris :no: :pesan', 'dan :n kesalahan lain (sel merah).', 'Tidak Bisa Diproses', 'Hapus Data :nama?',
        '":nama" akan dihapus dan tidak dapat dikembalikan.', 'Tambah Kolom', 'Ubah nama kolom', 'Hapus kolom', 'Hapus Kolom :nama?', 'Kolom ":nama" beserta isinya di semua baris akan dihapus dan tidak dapat dikembalikan.'];
@endphp

@section('judul', __('Device Access'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pengguna.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/akses-perangkat.css') }}">
    <script src="{{ $berkas('js/akses-perangkat.js') }}" defer></script>
@endpush

@section('isi')
    <div class="pengguna">
        <header class="pengguna-judul">
            <span class="ikon-bulat"><x-ikon nama="anak-kunci" /></span>
            <div>
                <h1>{{ __('Device Access') }}</h1>
                <p class="redup">{{ __('Akun login router, cloud, dan switch') }}</p>
            </div>
            <div class="pengguna-tombol">
                <button type="button" class="tombol" id="ap-lihat" aria-pressed="false"><x-ikon nama="mata" /><x-ikon nama="mata-tutup" /> <span>{{ __('Tampilkan Password') }}</span></button>
                <button type="button" class="tombol tombol-utama" id="ap-simpan" disabled><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            </div>
        </header>

        <section class="ap-buku" aria-label="{{ __('Device Access') }}">
            <div class="ap-atas">
                <span class="ap-sel" id="ap-sel" aria-hidden="true">A1</span>
                <div class="ap-tambah">
                    <button type="button" class="tombol" id="ap-baris-baru"><x-ikon nama="tambah" /> {{ __('Tambah Baris') }}</button>
                    <button type="button" class="tombol" id="ap-kolom-baru"><x-ikon nama="tambah" /> {{ __('Tambah Kolom') }}</button>
                </div>
                <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="ap-cari" placeholder="{{ __('Cari di sheet ini') }}" aria-label="{{ __('Cari di sheet ini') }}" autocomplete="off"></label>
            </div>
            <div class="ap-gulir"><table class="ap-tabel" id="ap-tabel"></table></div>
            <div class="ap-bawah">
                <div class="ap-tab" role="tablist" aria-label="{{ __('Sheet') }}" id="ap-tab"></div>
                <div class="ap-info" id="ap-info" role="status"></div>
            </div>
        </section>
    </div>

    <dialog class="dialog" id="ap-dialog" aria-labelledby="ap-dialog-judul">
        <form method="dialog">
            <h2 id="ap-dialog-judul"></h2>
            <div class="ap-dialog-isi"></div>
            <div class="dialog-aksi">
                <button class="tombol" value="" data-tutup>{{ __('Tutup') }}</button>
                <button class="tombol" value="" data-batal>{{ __('Batal') }}</button>
                <button class="tombol tombol-bahaya" value="ya" data-ya>{{ __('Ya, hapus') }}</button>
            </div>
        </form>
    </dialog>

    <dialog class="dialog" id="ap-kolom" aria-labelledby="ap-kolom-judul">
        <form>
            <h2 id="ap-kolom-judul"></h2>
            <label class="ap-nama">{{ __('Nama kolom') }}<input name="nama" required maxlength="50" autocomplete="off" aria-describedby="ap-kolom-salah"></label>
            <p class="galat" id="ap-kolom-salah" role="alert"></p>
            <div class="dialog-aksi">
                <button type="button" class="tombol" data-batal>{{ __('Batal') }}</button>
                <button class="tombol tombol-utama">{{ __('Simpan') }}</button>
            </div>
        </form>
    </dialog>

    @foreach (['ubah', 'silang', 'sampah', 'centang'] as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach
    <script type="application/json" id="data-akses">{!! json_encode([
        'alamat' => ['simpan' => route('akses-perangkat.simpan'), 'hapus' => route('akses-perangkat.hapus'), 'password' => route('akses-perangkat.password'), 'kolom' => route('akses-perangkat.kolom'), 'kolomHapus' => route('akses-perangkat.kolom.hapus')],
        'token' => csrf_token(),
        'kolom' => $kolom,
        'tambahan' => $tambahan,
        'data' => $data,
        'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
