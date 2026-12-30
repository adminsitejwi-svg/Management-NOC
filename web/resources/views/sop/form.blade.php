{{-- Tulis / edit SOP. Disimpan oleh js/sop-form.js. $sop kosong = baru. --}}
@extends('insiden.kerangka', ['ikon' => $sop ? 'sunting' : 'tambah'])

{{-- Dibuka dari sebuah buku: Kembali menuju buku itu lagi. --}}
@php $asal = $sop ? null : $rak->pluck('judul')->first(fn ($j) => $j !== null && mb_strtolower($j) === mb_strtolower($awal['buku'])); @endphp

@section('judul', $sop ? __('Edit SOP') : __('Buat SOP'))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/sop.css') }}?v={{ filemtime(public_path('css/sop.css')) }}">
    <script src="{{ asset('js/sop-form.js') }}?v={{ filemtime(public_path('js/sop-form.js')) }}" defer></script>
@endpush

@section('tombol')
    <a class="rak-polos" href="{{ $sop?->selesai_pada ? route('sop.lihat', $sop->id) : ($asal ? route('sop.buku', ['judul' => $asal]) : route('sop')) }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@section('insiden')
    <form id="sop-form">
        <section class="sop-info">
        <h2 class="sop-bagian">{{ __('Informasi SOP') }}</h2>
        <div class="rak-panel rak-isian">
            <div class="penuh">
                <label for="sop-buku">{{ __('Judul buku') }}</label>
                <input type="text" id="sop-buku" list="sop-daftar-buku" maxlength="150" autocomplete="off" value="{{ $sop ? $sop->buku : $awal['buku'] }}">
                <datalist id="sop-daftar-buku">@foreach ($rak->pluck('judul')->filter() as $j)<option value="{{ $j }}"></option>@endforeach</datalist>
            </div>
            <div class="penuh">
                <label for="sop-bab">{{ __('Sub judul') }}</label>
                <input type="text" id="sop-bab" list="sop-daftar-bab" maxlength="150" autocomplete="off" value="{{ $sop ? $sop->bab : $awal['bab'] }}">
                <datalist id="sop-daftar-bab"></datalist>
            </div>
            <div class="penuh">
                <label for="sop-judul">{{ __('Judul SOP') }} <b>*</b></label>
                <input type="text" id="sop-judul" maxlength="200" autocomplete="off" value="{{ $sop?->judul }}">
            </div>
            <div class="penuh">
                <label for="sop-keterangan">{{ __('Tujuan SOP') }}</label>
                <textarea id="sop-keterangan" rows="5" maxlength="5000">{{ $sop?->keterangan }}</textarea>
            </div>
        </div>
        </section>

        <section class="sop-langkah-semua">
        <h2 class="sop-bagian">{{ __('Rangkaian SOP') }}</h2>
        <ol id="sop-langkah"></ol>
        <button type="button" class="rak-polos" id="sop-tambah"><x-ikon nama="tambah" /> {{ __('Tambah langkah SOP') }}</button>
        </section>

        <p class="rak-galat" id="sop-galat" role="alert" hidden></p>
        <div class="sop-simpan">
            <button type="button" class="rak-polos" data-simpan="draft"><x-ikon nama="simpan" /> {{ __('Simpan draft') }}</button>
            <button type="button" class="rak-biru" data-simpan="selesai"><x-ikon nama="centang" /> {{ __('Selesai, masukkan ke buku') }}</button>
        </div>
    </form>

    <template id="sop-baris">
        <li class="sop-baris">
            <div class="sop-baris-kepala">
                <b></b>
                <div class="insiden-geser">
                    <button type="button" data-geser="-1" title="{{ __('Naikkan') }}" aria-label="{{ __('Naikkan') }}"><x-ikon nama="panah-atas" /></button>
                    <button type="button" data-geser="1" title="{{ __('Turunkan') }}" aria-label="{{ __('Turunkan') }}"><x-ikon nama="panah-bawah" /></button>
                    <button type="button" data-buang title="{{ __('Hapus langkah') }}" aria-label="{{ __('Hapus langkah') }}"><x-ikon nama="sampah" /></button>
                </div>
            </div>
            <div class="sop-baris-isi">
            <div class="rak-isian">
                <div class="penuh"><label>{{ __('Judul langkah SOP') }}<input type="text" data-isian="judul" maxlength="200" autocomplete="off"></label></div>
                <div class="penuh"><label>{{ __('Uraian langkah SOP') }}<textarea data-isian="isi" rows="4" maxlength="10000"></textarea></label></div>
            </div>
            <div class="sop-pilih">
                <img alt="" hidden>
                <label class="rak-polos"><x-ikon nama="gambar" /> <span></span><input type="file" class="tersembunyi" accept=".jpg,.jpeg,.png,.webp"></label>
                <button type="button" class="rak-polos" data-copot hidden><x-ikon nama="silang" /> {{ __('Hapus gambar') }}</button>
            </div>
            </div>
        </li>
    </template>
    <script type="application/json" id="data-sop">{!! json_encode([
        // Saran sub judul mengikuti judul buku yang sedang diisi.
        'rak' => $rak->map(fn ($b) => ['judul' => mb_strtolower($b['judul'] ?? ''), 'bab' => $b['bab']->pluck('judul')->filter()->values()]),
        'simpan' => $sop ? route('sop.ubah', $sop->id) : route('sop.buat'),
        'token' => csrf_token(),
        'baru' => $sop === null,
        'judul' => (string) $sop?->judul,
        'selesai' => $sop?->selesai_pada !== null,
        'langkah' => $sop ? $sop->langkah->map(fn ($l) => ['id' => $l->id, 'judul' => $l->judul, 'isi' => $l->isi, 'gambar' => $l->alamatGambar()]) : [],
        'kata' => collect(['Langkah SOP :n', 'Tambah gambar SOP', 'Ganti gambar SOP', 'Judul SOP wajib diisi.', 'Isi minimal satu langkah.', 'Gambar harus JPG, PNG, atau WEBP.', 'Gambar maksimal 5 MB.', 'Menyimpan...', 'Mengunggah gambar :a dari :b...',
            'Teksnya sudah tersimpan, tetapi gambar langkah :n gagal:', 'Sesi login habis. Muat ulang halaman ini untuk login lagi.', 'Permintaan ditolak.', 'Server tidak bisa dihubungi. Coba lagi.', 'Data ini sudah dihapus.'])->mapWithKeys(fn ($k) => [$k => __($k)]),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
