@extends('layout')

@php($berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)))

@section('judul', __('Data Topologi'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/topologi.css') }}">
    <script src="{{ $berkas('js/topologi.js') }}" defer></script>
@endpush

@section('isi')
    <x-sinkron />
    <div class="topo">
        <header class="topo-judul">
            <span class="topo-ikon"><x-ikon nama="topologi" /></span>
            <div>
                <h1>{{ __('Data Topologi') }}</h1>
                <p>{{ __('Gambar topologi semua jaringan dengan draw.io') }}</p>
            </div>
            <div class="topo-judul-aksi">
                @if (auth()->user()->isAdmin() || in_array('data-teknis', auth()->user()->halamanBoleh(), true))
                    <a href="{{ route('data-teknis') }}" class="topo-tombol topo-polos"><x-ikon nama="panah-kiri" /> {{ __('Data Teknis') }}</a>
                @endif
                <button type="button" class="topo-tombol topo-polos topo-import" data-import><x-ikon nama="unggah" /> {{ __('Import Topologi') }}</button>
                <button type="button" class="topo-tombol topo-buat" data-buat><x-ikon nama="tambah" /> {{ __('Buat Topologi') }}</button>
            </div>
        </header>

        <div class="topo-atur">
            <label class="topo-cari"><x-ikon nama="cari" /><input type="search" id="cari-topologi" placeholder="{{ __('Cari nama, keterangan...') }}" aria-label="{{ __('Cari topologi') }}" autocomplete="off"></label>
            <span class="topo-jumlah" id="jumlah-topologi" role="status" data-semua="{{ __(':n topologi') }}" data-saring="{{ __(':a dari :n topologi') }}">{{ __(':n topologi', ['n' => count($topologi)]) }}</span>
        </div>

        @if ($topologi->isEmpty())
            <div class="topo-kosong">
                <span><x-ikon nama="topologi" /></span>
                <h2>{{ __('Belum ada topologi') }}</h2>
                <p>{{ __('Klik tombol Buat Topologi di kanan atas, lalu gambar topologinya di editor draw.io.') }}</p>
            </div>
        @else
            <div class="topo-kisi">
                @foreach ($topologi as $t)
                    @php($ada = $t->adaGambar())
                    <article class="topo-kartu" data-cari="{{ mb_strtolower($t->nama.' '.$t->keterangan) }}">
                        <a href="{{ route('topologi.lihat', $t) }}" class="topo-gambar" title="{{ __('Lihat topologi') }}" aria-label="{{ __('Lihat topologi') }}: {{ $t->nama }}">
                            @if ($ada)
                                <img src="{{ $t->alamatGambar() }}" alt="" loading="lazy">
                            @else
                                <span><x-ikon nama="ubah-tambah" /> {{ __('Belum digambar') }}</span>
                            @endif
                        </a>
                        <div class="topo-isi">
                            <div class="topo-kepala">
                                <div>
                                    <h2>{{ $t->nama }}</h2>
                                    <p class="topo-meta"><x-ikon nama="jam" /> {{ $t->waktu() }}@if ($t->updated_by) &middot; {{ $t->updated_by }}@endif</p>
                                </div>
                                <button type="button" class="topo-aksi" title="{{ __('Ubah nama / keterangan') }}" aria-label="{{ __('Ubah nama / keterangan') }}: {{ $t->nama }}"
                                    data-ubah="{{ route('topologi.ubah', $t) }}" data-nama="{{ $t->nama }}" data-keterangan="{{ $t->keterangan }}"><x-ikon nama="info" /></button>
                                <button type="button" class="topo-aksi topo-aksi-hapus" title="{{ __('Hapus') }}" aria-label="{{ __('Hapus') }}: {{ $t->nama }}"
                                    data-hapus="{{ route('topologi.hapus', $t) }}" data-nama="{{ $t->nama }}"><x-ikon nama="sampah" /></button>
                            </div>
                            <p class="topo-ket">{{ $t->keterangan ?: __('Tidak ada keterangan.') }}</p>
                            <div class="topo-tombol-baris">
                                <a href="{{ route('topologi.lihat', $t) }}" class="topo-tombol"><x-ikon nama="mata" /> View</a>
                                <a href="{{ route('topologi.editor', $t) }}" class="topo-tombol topo-polos" title="{{ __('Edit di draw.io') }}"><x-ikon nama="sunting" /> Edit</a>
                                @if ($ada)
                                    @php($ext = $t->ekstensiGambar())
                                    <a href="{{ route('topologi.unduh', $t) }}" class="topo-tombol topo-polos" title="{{ __('Unduh :ext', ['ext' => $ext]) }}" data-tanpa-memuat><x-ikon nama="unduh" /> {{ $ext }}</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <p class="topo-kosong topo-nihil" id="nihil-topologi" hidden>{{ __('Tidak ada topologi yang cocok dengan pencarian.') }}</p>
        @endif
    </div>

    <dialog class="topo-dialog" id="dialog-topologi" aria-labelledby="judul-form-topologi">
        <form method="post" data-buat="{{ route('topologi.buat') }}">
            @csrf
            <input type="hidden" name="_method" value="post">
            <header>
                <h2 id="judul-form-topologi" data-baru="{{ __('Buat Topologi') }}" data-lama="{{ __('Ubah Info Topologi') }}"></h2>
                <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
            </header>
            <label>{{ __('Nama Topologi') }} <em>*</em><input name="nama" maxlength="150" required pattern=".*\S.*" autocomplete="off" placeholder="{{ __(' Topologi Backbone Palu') }}"></label>
            <label>{{ __('Keterangan') }}<textarea name="keterangan" rows="3" maxlength="5000" placeholder="{{ __('Jalur main & backup POP Palu - BTS') }}"></textarea></label>
            <p class="topo-petunjuk">{{ __('Setelah disimpan, editor draw.io langsung terbuka untuk mulai menggambar.') }}</p>
            <div class="topo-dialog-aksi">
                <button class="topo-tombol"><x-ikon nama="simpan" /> <span id="simpan-topologi" data-baru="{{ __('Simpan & Buka Editor') }}" data-lama="{{ __('Simpan') }}"></span></button>
                <button type="button" class="topo-tombol topo-batal" data-tutup>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    <dialog class="topo-dialog" id="dialog-import-topologi" aria-labelledby="judul-import-topologi">
        <form method="post" action="{{ route('topologi.import') }}" enctype="multipart/form-data">
            @csrf
            <header>
                <h2 id="judul-import-topologi">{{ __('Import Topologi') }}</h2>
                <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
            </header>
            <label>{{ __('Nama Topologi') }} <em>*</em><input name="nama" maxlength="150" required pattern=".*\S.*" autocomplete="off" placeholder="{{ __('Topologi Backbone Palu') }}"></label>
            <div class="topo-kolom">
                <span class="topo-label">{{ __('Foto Topologi (JPG / PNG)') }} <em>*</em></span>
                <div class="topo-unggah" data-unggah-area>
                    <input type="file" name="gambar" accept=".jpg,.jpeg,.png,image/jpeg,image/png" aria-label="{{ __('Foto Topologi (JPG / PNG)') }}" required>
                    <div class="topo-unggah-kosong" data-unggah-kosong>
                        <x-ikon nama="unggah" />
                        <strong>{{ __('Pilih atau seret foto JPG / PNG ke sini') }}</strong>
                        <small>{{ __('Hanya file foto .jpg, .jpeg, atau .png (maks. 20 MB)') }}</small>
                    </div>
                    <div class="topo-unggah-pratinjau" data-unggah-pratinjau hidden>
                        <img alt="">
                        <span data-unggah-info></span>
                    </div>
                </div>
                <small class="topo-galat" data-unggah-galat hidden data-format="{{ __('File harus berupa foto JPG atau PNG.') }}" data-ukuran="{{ __('Ukuran foto terlalu besar (maks. 20 MB).') }}"></small>
            </div>
            <label>{{ __('Keterangan') }}<textarea name="keterangan" rows="3" maxlength="5000" placeholder="{{ __('Jalur main & backup POP Palu - BTS') }}"></textarea></label>
            <p class="topo-petunjuk">{{ __('Foto akan otomatis diubah menjadi diagram draw.io agar langsung bisa diedit.') }}</p>
            <div class="topo-dialog-aksi">
                <button class="topo-tombol"><x-ikon nama="unggah" /> {{ __('Import Topologi') }}</button>
                <button type="button" class="topo-tombol topo-batal" data-tutup>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    <dialog class="topo-tanya" id="dialog-hapus-topologi" aria-labelledby="judul-hapus-topologi">
        <form method="post">
            @csrf
            @method('delete')
            <i aria-hidden="true">!</i>
            <h2 id="judul-hapus-topologi">{{ __('Hapus Topologi?') }}</h2>
            <p>"<b></b>" {{ __('beserta gambarnya akan dihapus dan tidak dapat dikembalikan.') }}</p>
            <div><button class="bahaya">{{ __('Ya, Hapus!') }}</button> <button type="button" data-tutup autofocus>{{ __('Batal') }}</button></div>
        </form>
    </dialog>
@endsection
