{{-- Data Teknis > NetMon: kartu link website monitoring; tambah, edit, dan hapus lewat pop up (js/netmon.js). --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $warna = ['#2f6bff', '#10b981', '#8b5cf6', '#f59e0b', '#06b6d4', '#ef4444', '#ec4899', '#14b8a6'];
@endphp

@section('judul', 'NetMon')

@push('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/netmon.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    <script src="{{ $berkas('js/netmon.js') }}" defer></script>
@endpush

@section('isi')
    <div class="rak-dc nm">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="aktivitas" /></span>
            <div>
                <h1>NetMon</h1>
                <p>{{ __('Kumpulan link website monitoring jaringan NOC') }}</p>
            </div>
            <div class="nm-tombol">
                @if (auth()->user()->isAdmin() || in_array('data-teknis', auth()->user()->halamanBoleh(), true))
                    <a href="{{ route('data-teknis') }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Data Teknis') }}</a>
                @endif
                <button type="button" class="rak-biru" data-form="{{ route('netmon.buat') }}"><x-ikon nama="tambah" /> {{ __('Tambah NetMon') }}</button>
            </div>
        </div>

        <div class="nm-atas">
            <div class="rak-cari"><x-ikon nama="cari" /><input type="search" id="cari-netmon" placeholder="{{ __('Cari judul, link, keterangan...') }}" aria-label="{{ __('Cari NetMon') }}" autocomplete="off"></div>
            <span class="nm-jumlah" id="jumlah-netmon" role="status" data-saring="{{ __(':a dari :n link') }}">{{ __(':n link', ['n' => count($netmon)]) }}</span>
        </div>

        @if ($netmon->isEmpty())
            <div class="rak-panel nm-kosong">
                <span><x-ikon nama="bola" /></span>
                <h2>{{ __('Belum ada NetMon') }}</h2>
                <p>{{ __('Klik tombol Tambah NetMon di kanan atas untuk menambahkan link website monitoring.') }}</p>
            </div>
        @else
            <ul class="nm-kisi">
                @foreach ($netmon as $n)
                    <li class="nm-kartu" style="--nm: {{ $warna[$loop->index % 8] }}" data-cari="{{ mb_strtolower("{$n->judul} {$n->link} {$n->keterangan}") }}">
                        <div class="nm-kepala">
                            <span class="nm-ikon"><x-ikon nama="aktivitas" /></span>
                            <div>
                                <h2>{{ $n->judul }}</h2>
                                <p title="{{ $n->link }}"><x-ikon nama="sambung" /> <span>{{ $n->host() }}</span></p>
                            </div>
                            <button type="button" title="Edit" aria-label="Edit {{ $n->judul }}" data-form="{{ route('netmon.ubah', $n) }}" data-isi="{{ json_encode($n->only('judul', 'link', 'keterangan')) }}"><x-ikon nama="sunting" /></button>
                            <button type="button" class="is-hapus" title="{{ __('Hapus') }}" aria-label="{{ __('Hapus') }} {{ $n->judul }}" data-hapus="{{ route('netmon.hapus', $n) }}" data-teks="{{ __('":x" akan dihapus dan tidak dapat dikembalikan.', ['x' => $n->judul]) }}"><x-ikon nama="sampah" /></button>
                        </div>
                        <p class="nm-ket">{{ $n->keterangan ?: __('Tidak ada keterangan.') }}</p>
                        <a class="rak-biru" href="{{ $n->link }}" target="_blank" rel="noopener noreferrer"><x-ikon nama="keluar-tab" /> {{ __('Buka Link') }}</a>
                    </li>
                @endforeach
            </ul>
            <p class="rak-panel nm-nihil" id="nihil-netmon" hidden>{{ __('Tidak ada NetMon yang cocok dengan pencarian.') }}</p>
        @endif
    </div>

    <dialog class="rak-dialog nm-form" id="dialog-netmon" aria-labelledby="judul-netmon"
        @if ($errors->any()) data-lama="{{ json_encode(['alamat' => ($ubah = $netmon->find((int) old('id'))) ? route('netmon.ubah', $ubah) : route('netmon.buat'), 'edit' => (bool) $ubah] + array_map(fn ($v) => is_string($v) ? $v : '', ['judul' => old('judul'), 'link' => old('link'), 'keterangan' => old('keterangan')])) }}" @endif>
        <div class="rak-dialog-kepala">
            <h2 id="judul-netmon" data-baru="{{ __('Tambah NetMon') }}" data-edit="{{ __('Edit NetMon') }}"></h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <form method="post">
            @csrf
            <input type="hidden" name="_method" value="post">
            <input type="hidden" name="id">
            <div class="rak-isian">
                <div class="penuh">
                    <label for="nm-judul">{{ __('Judul') }} <b>*</b></label>
                    <input id="nm-judul" name="judul" maxlength="150" required placeholder="{{ __('Contoh: Monitoring Backbone') }}" autocomplete="off">
                </div>
                <div class="penuh">
                    <label for="nm-link">{{ __('Link Website') }} <b>*</b></label>
                    <input id="nm-link" name="link" maxlength="500" required placeholder="https://monitor.contoh.com" inputmode="url" autocomplete="off" aria-describedby="nm-petunjuk" data-salah="{{ __('Link harus diawali http:// atau https://') }}">
                    <small id="nm-petunjuk">{{ __('Tanpa http:// atau https:// akan otomatis memakai https://') }}</small>
                </div>
                <div class="penuh">
                    <label for="nm-keterangan">{{ __('Keterangan') }}</label>
                    <textarea id="nm-keterangan" name="keterangan" rows="3" maxlength="5000" placeholder="{{ __('Masukkan keterangan') }}"></textarea>
                </div>
            </div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    <dialog class="rak-dialog is-tanya" id="dialog-hapus" aria-labelledby="judul-hapus">
        <span class="rak-seru" aria-hidden="true">!</span>
        <h2 id="judul-hapus">{{ __('Hapus NetMon?') }}</h2>
        <p></p>
        <form method="post">
            @csrf
            @method('delete')
            <div class="rak-dialog-aksi">
                <button class="rak-merah">{{ __('Ya, Hapus!') }}</button>
                <button type="button" class="rak-abu" data-tutup autofocus>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>
@endsection
