{{-- Data Toko (Alfamidi): satu tabel untuk FO, Modem, dan VSAT; lihat, impor, ekspor, dan hapus lewat pop up (js/toko.js). $rute, $judul, $namaToko, $baris --}}
@extends('layout')

@php
    use App\Models\DataToko;
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $kata = [
        'Lihat', 'Ubah', 'Hapus', 'Lihat File', 'Unduh Dokumen', 'Buka Link', 'Buka di Google Drive', 'Data Lama', 'Titik Koordinat', 'Dibuat', 'Lihat :a', 'No', 'Aksi', 'Koneksi', 'Semua Bulan', 'Semua Branch', 'Semua Perusahaan',
        'Data toko belum tersedia. Klik Tambah atau Import untuk mengisinya.', 'Tidak ada yang cocok dengan pencarian.', 'Menampilkan :a - :b dari :n data', '(disaring dari :n data)', 'Sebelumnya', 'Selanjutnya',
        'Tidak ada data yang bisa diexport.', ':n baris disalin.', 'Data gagal disalin.', '":x" yang dihapus tidak dapat dikembalikan.', 'Ganti data :a?', 'Semua data :a :b akan dihapus lalu diisi ulang dari file.',
        'Memproses...', 'Import', 'Import gagal, coba lagi.', 'Pilih file Excel terlebih dahulu.', 'Pilih perusahaan untuk data di file ini.', 'Ukuran file maksimal 5 MB.',
    ];
    $data = [
        'alamat' => route($rute), 'judul' => $judul, 'baris' => $baris, 'bahasa' => app()->getLocale(),
        'umum' => array_map(__(...), DataToko::UMUM),
        'isian' => array_map(fn (array $i) => [__($i[0]), $i[1], __($i[3])], DataToko::ISIAN),
        'bagian' => array_map(fn (array $b) => ['nama' => $b['nama'], 'grup' => collect($b['grup'])->mapWithKeys(fn ($k, $g) => [__($g) => $k])], DataToko::BAGIAN),
        'perusahaan' => DataToko::PERUSAHAAN,
        'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ];
    $ekspor = ['salin' => ['salin', 'Copy'], 'csv' => ['daftar', 'Export CSV'], 'xlsx' => ['kisi', 'Export Excel'], 'pdf' => ['dokumen', 'Export PDF']];
@endphp

@section('judul', $judul)

@push('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/sla.css', 'css/toko.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    @foreach (['js/ekspor.js', 'js/toko.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
@endpush

@section('isi')
    <div class="rak-dc sla tk">
        <div class="rak-panel rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="toko" /></span>
            <div>
                <h1>{{ $judul }}</h1>
                <p>{{ $judul }} FO, Modem &amp; VSAT SAT Group</p>
            </div>
            <div class="tk-tombol">
                <a href="{{ route('kartu-toko') }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Data Toko') }}</a>
                <button type="button" class="rak-biru is-hijau" data-buka="tk-impor"><x-ikon nama="unggah" /> Import</button>
                <button type="button" class="rak-biru" data-buka="tk-pilih"><x-ikon nama="tambah" /> {{ __('Tambah') }}</button>
            </div>
        </div>

        <div class="rak-panel">
            <div class="rak-alat tk-saring">
                <div class="rak-tombol">
                    <select class="rak-pilih" id="tk-per" aria-label="{{ __('Tampilkan') }}">@foreach ([10, 15, 25, 50] as $n)<option>{{ $n }}</option>@endforeach<option value="0">{{ __('Semua') }}</option></select>
                    <select class="rak-pilih" id="tk-bulan" aria-label="{{ __('Bulan') }}"></select>
                    <select class="rak-pilih" id="tk-koneksi" aria-label="{{ __('Koneksi') }}">
                        <option value="">{{ __('Semua Koneksi') }}</option>
                        @foreach (DataToko::BAGIAN as $k => $b)<option value="{{ $k }}">{{ $b['nama'] }}</option>@endforeach
                    </select>
                    <select class="rak-pilih" id="tk-branch" aria-label="Branch"></select>
                    <select class="rak-pilih" id="tk-perusahaan" aria-label="{{ __('Perusahaan') }}"></select>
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
            <div class="rak-gulir" tabindex="0" role="region" aria-label="{{ $judul }}">
                <table id="tk-tabel"><thead></thead><tbody></tbody></table>
            </div>
            <div class="rak-kaki">
                <span id="tk-info"></span>
                <nav id="tk-hal" aria-label="{{ __('Halaman') }}"></nav>
            </div>
        </div>
    </div>

    <dialog class="rak-dialog tk-kecil" id="tk-pilih" aria-labelledby="judul-pilih">
        <div class="rak-dialog-kepala">
            <h2 id="judul-pilih">{{ __('Pilih Koneksi') }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <p>{{ __('Pilih jenis koneksi toko, lalu form-nya terbuka otomatis.') }}</p>
        @foreach (DataToko::BAGIAN as $k => $b)
            <a class="tk-jenis" href="{{ route($rute.'.tambah', $k) }}">
                <span data-k="{{ $k }}"><x-ikon :nama="$b['ikon']" /></span>
                <span><b>{{ $b['nama'] }}</b><small>{{ collect($b['grup'])->keys()->map(fn ($g) => trim(str_replace('(Jika Ada)', '', $g)))->map(fn ($g) => __($g))->join(' · ') }}</small></span>
                <x-ikon nama="kanan" />
            </a>
        @endforeach
    </dialog>

    <dialog class="rak-dialog tk-kecil" id="tk-impor" aria-labelledby="judul-impor">
        <div class="rak-dialog-kepala">
            <h2 id="judul-impor">Import {{ $judul }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <form method="post" action="{{ route($rute.'.impor') }}" novalidate>
            @csrf
            <p class="rak-galat" role="alert" hidden></p>
            <div class="rak-isian">
                <div class="penuh">
                    <label for="i-kategori">{{ __('Import ke Koneksi') }}</label>
                    <select id="i-kategori" name="kategori">@foreach (DataToko::BAGIAN as $k => $b)<option value="{{ $k }}">{{ $b['nama'] }}</option>@endforeach</select>
                    <small>{{ __('Semua baris di file masuk sebagai koneksi ini.') }}</small>
                </div>
                <div class="penuh"><label for="i-file">{{ __('File Excel (.xlsx / .xls)') }}</label><input type="file" id="i-file" name="file" accept=".xlsx,.xls"></div>
                <div class="penuh">
                    <label for="i-perusahaan">{{ __('Perusahaan') }}</label>
                    <select id="i-perusahaan" name="perusahaan"><option value="">{{ __('-- Pilih Perusahaan --') }}</option>@foreach (DataToko::PERUSAHAAN as $p)<option>{{ $p }}</option>@endforeach</select>
                    <small>{{ __('Semua data di file akan dicatat sebagai data perusahaan ini.') }}</small>
                </div>
            </div>
            <fieldset class="tk-mode">
                <legend>{{ __('Jika perusahaan itu sudah punya data di koneksi tersebut') }}</legend>
                <label><input type="radio" name="mode" value="ganti" checked><span><b>{{ __('Ganti') }}</b>: {{ __('hapus semua data koneksi dan perusahaan itu, lalu isi dari file. Koneksi lain tidak berubah.') }}</span></label>
                <label><input type="radio" name="mode" value="tambah"><span><b>{{ __('Tambahkan') }}</b>: {{ __('data lama tetap, kode toko yang sudah ada di tanggal yang sama dilewati.') }}</span></label>
            </fieldset>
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
        <h2 id="judul-tanya"></h2>
        <p></p>
        <form method="dialog">
            <div class="rak-dialog-aksi">
                <button class="rak-merah" value="ya"></button>
                <button class="rak-abu" value="" autofocus>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>
    <form method="post" id="tk-hapus" data-judul="{{ __('Hapus Data?') }}" data-ya="{{ __('Ya, Hapus!') }}" data-impor="{{ __('Ya, Import') }}" hidden>@csrf @method('delete')</form>
    <form method="post" id="tk-excel" action="{{ route($rute.'.ekspor') }}" hidden>@csrf<input name="ids"></form>

    @foreach (['mata', 'sunting', 'sampah', 'bawah', 'sambung', 'dokumen'] as $i)<template data-ikon="{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach
    @foreach (DataToko::BAGIAN as $k => $b)<template data-ikon="k-{{ $k }}"><x-ikon :nama="$b['ikon']" /></template>@endforeach
    <script type="application/json" id="data-toko">@json($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
