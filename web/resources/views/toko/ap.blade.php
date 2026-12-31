{{-- Data AP: tabel AP di toko; lihat, impor, dan hapus lewat pop up, whitelist dicentang langsung di tabel (js/data-ap.js). $baris --}}
@extends('layout')

@php
    use App\Models\DataAp;
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $kata = [
        'Lihat', 'Ubah', 'Hapus', 'No', 'Aksi', 'Lihat Foto', 'Google Drive', 'Buka Link', 'Semua Bulan', 'Sudah', 'Belum', 'Buka AP :a',
        'Data AP belum tersedia. Klik Tambah atau Import untuk mengisinya.', 'Tidak ada yang cocok dengan pencarian.', 'Menampilkan :a - :b dari :n data', '(disaring dari :n data)', 'Sebelumnya', 'Selanjutnya',
        'Tidak ada data yang bisa diexport.', ':n baris disalin.', 'Data gagal disalin.', '":x" yang dihapus tidak dapat dikembalikan.', ':a :b tersimpan.', 'Gagal menyimpan, coba lagi.',
        'Memproses...', 'Import', 'Import gagal, coba lagi.', 'Pilih file Excel terlebih dahulu.', 'Ukuran file maksimal 5 MB.',
    ];
    $data = [
        'alamat' => route('data-ap'), 'judul' => __('Data AP'), 'baris' => $baris, 'bahasa' => app()->getLocale(), 'kolom' => array_map(__(...), DataAp::KOLOM),
        'status' => collect(DataAp::STATUS)->mapWithKeys(fn ($s) => [$s => __($s)]), 'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ];
    $ekspor = ['salin' => ['salin', 'Copy'], 'csv' => ['daftar', 'Export CSV'], 'xlsx' => ['kisi', 'Export Excel'], 'pdf' => ['dokumen', 'Export PDF']];
@endphp

@section('judul', __('Data AP'))

@push('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/sla.css', 'css/toko.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    @foreach (['js/ekspor.js', 'js/data-ap.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
@endpush

@section('isi')
    <div class="rak-dc sla tk">
        <div class="rak-panel rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="antena" /></span>
            <div>
                <h1>{{ __('Data AP') }}</h1>
                <p>{{ __('Pendataan pemasangan AP di toko Alfamidi dan Lawson') }}</p>
            </div>
            <div class="tk-tombol">
                <a href="{{ route('kartu-toko') }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Data Toko') }}</a>
                <button type="button" class="rak-biru is-hijau" data-buka="tk-impor"><x-ikon nama="unggah" /> Import</button>
                <a href="{{ route('data-ap.tambah') }}" class="rak-biru"><x-ikon nama="tambah" /> {{ __('Tambah') }}</a>
            </div>
        </div>

        <div class="rak-panel">
            <div class="rak-alat tk-saring">
                <div class="rak-tombol">
                    <select class="rak-pilih" id="tk-per" aria-label="{{ __('Tampilkan') }}">@foreach ([10, 15, 25, 50] as $n)<option>{{ $n }}</option>@endforeach<option value="0">{{ __('Semua') }}</option></select>
                    <select class="rak-pilih" id="tk-bulan" aria-label="{{ __('Bulan') }}"></select>
                    <select class="rak-pilih" id="tk-toko" aria-label="{{ __('Toko') }}">
                        <option value="">{{ __('Semua Toko') }}</option>
                        @foreach (DataAp::TOKO as $t => $model)<option>{{ $t }}</option>@endforeach
                    </select>
                    <select class="rak-pilih" id="tk-whitelist" aria-label="Whitelist">
                        <option value="">{{ __('Semua Whitelist') }}</option>
                        <option value="lengkap">{{ __('EDC dan PDT sudah') }}</option>
                        <option value="edc">{{ __('EDC belum') }}</option>
                        <option value="pdt">{{ __('PDT belum') }}</option>
                    </select>
                    <select class="rak-pilih" id="tk-status" aria-label="{{ __('Status Remote') }}">
                        <option value="">{{ __('Semua Status Remote') }}</option>
                        @foreach (DataAp::STATUS as $s)<option value="{{ $s }}">{{ __($s) }}</option>@endforeach
                        <option value="-">{{ __('Belum diisi') }}</option>
                    </select>
                </div>
                <div class="rak-tombol">
                    <div class="rak-cari"><x-ikon nama="cari" /><input type="search" id="tk-cari" placeholder="{{ __('Cari data...') }}" aria-label="{{ __('Cari data...') }}" autocomplete="off"></div>
                    <button type="button" class="rak-polos" id="tk-reset"><x-ikon nama="segar" /> Reset</button>
                    <details class="ekspor rak-ekspor">
                        <summary class="rak-polos"><x-ikon nama="unduh" /> <span>Export</span> <x-ikon nama="bawah" /></summary>
                        <div>
                            @foreach ($ekspor as $cara => [$ikon, $teks])
                                <button type="button" data-ekspor="{{ $cara }}"><x-ikon :nama="$ikon" /> {{ $teks }}</button>
                            @endforeach
                        </div>
                    </details>
                </div>
            </div>
            <p id="tk-kabar" role="status"></p>
            <div class="rak-gulir" tabindex="0" role="region" aria-label="{{ __('Data AP') }}">
                <table id="tk-tabel"><thead></thead><tbody></tbody></table>
            </div>
            <div class="rak-kaki">
                <span id="tk-info"></span>
                <nav id="tk-hal" aria-label="{{ __('Halaman') }}"></nav>
            </div>
        </div>
    </div>

    <dialog class="rak-dialog tk-kecil" id="tk-impor" aria-labelledby="judul-impor">
        <div class="rak-dialog-kepala">
            <h2 id="judul-impor">Import {{ __('Data AP') }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <form method="post" action="{{ route('data-ap.impor') }}" novalidate>
            @csrf
            <p class="rak-galat" role="alert" hidden></p>
            <div class="rak-isian">
                <div class="penuh">
                    <label for="i-file">{{ __('File Excel (.xlsx / .xls)') }}</label>
                    <input type="file" id="i-file" name="file" accept=".xlsx,.xls">
                    <small>{{ __('Bisa unduhan Google Sheet Pendataan Pemasangan AP atau hasil export halaman ini. Kode dan nama toko dipisah otomatis.') }}</small>
                </div>
                <div class="penuh">
                    <label for="i-toko">{{ __('Toko') }}</label>
                    <select id="i-toko" name="toko">@foreach (DataAp::TOKO as $t => $model)<option @selected($t === 'Lawson')>{{ $t }}</option>@endforeach</select>
                    <small>{{ __('Dipakai untuk baris yang tidak menyebut Alfamidi atau Lawson.') }}</small>
                </div>
            </div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru is-hijau">Import</button>
                <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    <dialog class="rak-dialog" id="tk-lewat" aria-labelledby="judul-lewat">
        <h2 id="judul-lewat">{{ __('Sebagian baris dilewati') }}</h2>
        <ul></ul>
        <div class="rak-dialog-aksi is-kanan"><button type="button" class="rak-biru" data-tutup>OK</button></div>
    </dialog>

    <dialog class="rak-dialog is-detail" id="tk-lihat" aria-labelledby="judul-lihat">
        <div class="rak-dialog-kepala">
            <h2 id="judul-lihat"></h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <div id="tk-detail"></div>
        <div class="rak-dialog-aksi is-kanan"><button type="button" class="rak-abu" data-tutup>{{ __('Tutup') }}</button></div>
    </dialog>

    <dialog class="rak-dialog is-tanya" id="tk-tanya" aria-labelledby="judul-tanya">
        <span class="rak-seru" aria-hidden="true">!</span>
        <h2 id="judul-tanya">{{ __('Hapus Data?') }}</h2>
        <p></p>
        <form method="post">
            @csrf @method('delete')
            <div class="rak-dialog-aksi">
                <button class="rak-merah">{{ __('Ya, Hapus!') }}</button>
                <button type="button" class="rak-abu" data-tutup autofocus>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    @foreach (['mata', 'sunting', 'sampah', 'bawah', 'sambung', 'gambar', 'keluar-tab'] as $i)<template data-ikon="{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach
    <script type="application/json" id="data-ap">@json($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
