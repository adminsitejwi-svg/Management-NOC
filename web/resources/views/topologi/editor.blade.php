@extends('topologi.layar')

@php($berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)))

@section('isi')
    <header class="bar bar-editor">
        <a href="{{ route('topologi') }}" class="tb" id="kembali" aria-label="{{ __('Data Topologi') }}"><x-ikon nama="panah-kiri" /> <span>{{ __('Data Topologi') }}</span></a>
        <h1 class="nama" title="{{ $t->nama }}"><x-ikon nama="topologi" /> <span>{{ $t->nama }}</span></h1>
        <span class="status" id="status" role="status">
            @if ($t->gambar)
                <x-ikon nama="awan-centang" /> {{ __('Tersimpan') }} {{ $t->waktu() }}
            @else
                <x-ikon nama="ubah" /> {{ __('Belum pernah disimpan') }}
            @endif
        </span>
        <span class="sumber" id="sumber"></span>
        <button type="button" class="tb tb-utama" id="simpan" title="{{ __('Simpan') }} (Ctrl+S)"><x-ikon nama="simpan" /> <span>{{ __('Simpan') }}</span></button>
        @php($ext = $t->ekstensiGambar())
        <a href="{{ route('topologi.unduh', $t) }}" class="tb" id="unduh" title="{{ __('Unduh :ext', ['ext' => $ext]) }}" @if (! $t->gambar) hidden @endif><x-ikon nama="unduh" /> <span>{{ $ext }}</span></a>
    </header>

    <div class="memuat" id="memuat" role="status"></div>
    <iframe id="drawio" title="{{ __('Editor topologi draw.io') }}"></iframe>

    <dialog class="tanya" id="dialog-keluar" aria-labelledby="judul-keluar">
        <i aria-hidden="true">!</i>
        <h2 id="judul-keluar">{{ __('Perubahan belum disimpan') }}</h2>
        <p>{{ __('Keluar tanpa menyimpan? Perubahan terakhir akan hilang.') }}</p>
        <form method="dialog"><button class="bahaya" value="keluar">{{ __('Keluar tanpa simpan') }}</button> <button value="" autofocus>{{ __('Batal') }}</button></form>
    </dialog>
    <dialog class="tanya tanya-gagal" id="dialog-gagal" aria-labelledby="judul-gagal">
        <i aria-hidden="true">×</i>
        <h2 id="judul-gagal">{{ __('Gagal Menyimpan') }}</h2>
        <p></p>
        <form method="dialog"><button class="utama" autofocus>OK</button></form>
    </dialog>
@endsection

@push('skrip')
    <script type="application/json" id="data">{!! json_encode([
        'nama' => $t->nama,
        'xml' => (string) $t->xml,
        'bahasa' => app()->getLocale(),
        'drawio' => asset('drawio/index.html'),
        'simpan' => route('topologi.diagram', $t),
        'daftar' => route('topologi'),
        'token' => csrf_token(),
        'kata' => collect(['server aplikasi', 'Memuat editor draw.io dari :sumber...', 'Editor draw.io tidak bisa dimuat',
            'Editor tidak termuat dari server aplikasi maupun dari diagrams.net. Cek koneksi internet / jaringan, lalu coba lagi. Diagram yang sudah tersimpan tetap aman dan gambarnya tetap bisa diunduh dari halaman Data Topologi.',
            'Coba Lagi', 'Menyimpan...', 'Tersimpan', 'Belum disimpan', 'Gagal menyimpan', 'Gagal menyimpan topologi, coba lagi.',
            'Sesi login sudah habis. Jangan tutup halaman ini: login lagi di tab baru, lalu klik Simpan sekali lagi.',
        ])->mapWithKeys(fn ($k) => [$k => __($k)]),
    ], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <script src="{{ $berkas('js/topologi-editor.js') }}"></script>
@endpush
