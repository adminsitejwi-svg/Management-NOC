{{-- Data Teknis > Data IP Address: Perusahaan > Judul > Sub Judul > Subnet > Hostname dalam satu halaman (js/ip-address.js). --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $ikon = ['gedung', 'folder', 'jaringan', 'kanan', 'sunting', 'sampah', 'tambah', 'mata', 'panah-kiri', 'cari', 'server'];
    $kata = [
        'Semua', 'Perusahaan', 'Judul', 'Sub Judul', 'Belum ada judul di sini.', 'Belum ada subnet di sini.', 'Tidak ada yang cocok dengan pencarian.', ':n judul', ':n sub judul', ':n subnet', ':n hostname',
        'Subnet', 'Range IP', 'Lokasi', 'Pemakaian', 'Aksi', 'Hostname', 'Keterangan', 'IP Address', 'No', 'Ubah', 'Hapus', 'Lihat', 'Buka :x', 'Tambah', 'Edit',
        'Menampilkan :a - :b dari :n data', 'Sebelumnya', 'Selanjutnya', 'Terdaftar', 'Kosong', 'Jumlah IP', ':a dari :n IP terpakai', 'Tanpa keterangan', 'Belum ada hostname di subnet ini.',
        'Network', 'Broadcast', ':ip kosong, klik untuk mengisi', 'Blok sebelumnya', 'Blok berikutnya', 'Blok alamat', 'Peta IP hanya tersedia untuk IPv4. Hostname tetap bisa dicatat di tabel bawah.',
        '-- Pilih Judul --', '-- Pilih Judul dulu --', '-- Pilih Subnet --', '-- Tanpa Sub Judul --', '-- Langsung di bawah Judul --',
        'Format IPv4 tidak valid.', 'IP di luar subnet :x.', 'Alamat :x tidak bisa dipakai.', 'IP sudah dipakai :x.', 'IP tersedia di subnet ini.',
        'Hapus :x?', '":x" akan dihapus dan tidak dapat dikembalikan.', 'Data Kosong', 'Tidak ada data yang bisa diexport.', 'Data Subnet IP Address', 'Data Hostname',
        'Cek File', 'Membaca file...', 'Mengimport...', 'Import :n Hostname', 'Tidak ada yang bisa diimport', 'Import gagal, koneksi bermasalah atau sesi login habis. Coba lagi.',
        'Baru', 'Diperbarui', 'Dilewati', 'Ditolak', 'Baris', 'Status', 'Menampilkan :a dari :n baris.', 'File ini berasal dari subnet :a, sedangkan tujuan import :b. Pastikan subnet sudah benar.',
    ];
    $data = [
        'alamat' => route('ip-address'), 'perusahaan' => $perusahaan, 'judul' => $judul, 'sub' => $sub, 'subnet' => $subnet, 'host' => $host,
        'lama' => $lama, 'pesan' => $lama ? $errors->first() : null, 'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ];
    $ekspor = ['xlsx' => ['kisi', 'Export Excel'], 'csv' => ['daftar', 'Export CSV'], 'pdf' => ['dokumen', 'Export PDF']];
@endphp

@section('judul', __('Data IP Address'))

@push('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/ip-address.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    @foreach (['js/ekspor.js', 'js/ip-address.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
@endpush

@section('isi')
    <div class="rak-dc ip">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="bola" /></span>
            <div>
                <h1>{{ __('Data IP Address') }}</h1>
                <p>{{ __('Alokasi subnet dan hostname per perusahaan') }}</p>
            </div>
            <div class="ip-tombol">
                @if (auth()->user()->isAdmin() || in_array('data-teknis', auth()->user()->halamanBoleh(), true))
                    <a href="{{ route('data-teknis') }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Data Teknis') }}</a>
                @endif
                <details class="ekspor rak-ekspor">
                    <summary class="rak-biru"><x-ikon nama="tambah" /> <span>{{ __('Tambah') }}</span> <x-ikon nama="bawah" /></summary>
                    <div>
                        <button type="button" data-tambah="judul"><x-ikon nama="folder" /> {{ __('Judul') }}</button>
                        <button type="button" data-tambah="sub"><x-ikon nama="folder-tambah" /> {{ __('Sub Judul') }}</button>
                        <button type="button" data-tambah="subnet"><x-ikon nama="jaringan" /> Subnet</button>
                        <button type="button" data-tambah="host"><x-ikon nama="server" /> Hostname</button>
                    </div>
                </details>
            </div>
        </div>

        <div class="ip-lintas">
            <nav id="ip-jejak" aria-label="{{ __('Lokasi') }}"></nav>
            <div class="rak-cari"><x-ikon nama="cari" /><input type="search" id="ip-cari" placeholder="{{ __('Cari subnet, IP, hostname...') }}" aria-label="{{ __('Cari subnet, IP, hostname...') }}" autocomplete="off"></div>
        </div>

        {{-- Isi satu tingkat (perusahaan, judul, sub judul), atau satu subnet --}}
        <div id="ip-tingkat">
            <ul class="ip-kisi" id="ip-kotak"></ul>
            <section class="rak-panel">
                <div class="rak-judul">
                    <div><h2>Subnet</h2><p id="ip-ringkas" role="status"></p></div>
                    @include('ip-address-ekspor', ['tabel' => 'subnet'])
                </div>
                <div class="rak-gulir" tabindex="0" role="region" aria-label="Subnet"><table class="ip-tabel" id="tabel-subnet"></table></div>
                <div class="rak-kaki" id="kaki-subnet"></div>
            </section>
            <section class="rak-panel" id="ip-temuan" hidden>
                <div class="rak-judul"><div><h2>Hostname</h2></div></div>
                <div class="rak-gulir" tabindex="0" role="region" aria-label="Hostname"><table class="ip-tabel" id="tabel-temuan"></table></div>
                <div class="rak-kaki" id="kaki-temuan"></div>
            </section>
        </div>

        <div id="ip-subnet" hidden>
            <div class="ip-dua">
                <section class="rak-panel ip-info" id="ip-info"></section>
                <section class="rak-panel ip-peta" id="ip-peta"></section>
            </div>
            <section class="rak-panel">
                <div class="rak-judul">
                    <div><h2>Hostname</h2><p id="ip-ringkas-host" role="status"></p></div>
                    <div class="rak-tombol">
                        <button type="button" class="rak-polos" id="ip-buka-impor"><x-ikon nama="unggah" /> Import</button>
                        @include('ip-address-ekspor', ['tabel' => 'host'])
                    </div>
                </div>
                <div class="rak-gulir" tabindex="0" role="region" aria-label="Hostname"><table class="ip-tabel" id="tabel-host"></table></div>
                <div class="rak-kaki" id="kaki-host"></div>
            </section>
        </div>
    </div>

    @php $forms = ['judul' => __('Judul'), 'sub' => __('Sub Judul'), 'subnet' => 'Subnet', 'host' => 'Hostname']; @endphp
    @foreach ($forms as $jenis => $nama)
        <dialog class="rak-dialog ip-form" id="form-{{ $jenis }}" aria-labelledby="judul-form-{{ $jenis }}">
            <div class="rak-dialog-kepala">
                <h2 id="judul-form-{{ $jenis }}" data-baru="{{ __('Tambah') }} {{ $nama }}" data-edit="{{ __('Edit') }} {{ $nama }}"></h2>
                <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
            </div>
            <form method="post">
                @csrf
                <input type="hidden" name="_method" value="post">
                <input type="hidden" name="jenis" value="{{ $jenis }}">
                <input type="hidden" name="id">
                <p class="ip-pesan is-gagal" data-pesan role="alert" hidden></p>
                <div class="rak-isian">
                    @if ($jenis === 'judul')
                        <div class="penuh">
                            <label for="j-perusahaan">{{ __('Perusahaan') }} <b>*</b></label>
                            <select id="j-perusahaan" name="perusahaan" required>
                                <option value="">{{ __('-- Pilih Perusahaan --') }}</option>
                                @foreach ($perusahaan as $p)<option>{{ $p }}</option>@endforeach
                            </select>
                        </div>
                        <div class="penuh">
                            <label for="j-judul">{{ __('Judul') }} <b>*</b></label>
                            <input id="j-judul" name="judul" maxlength="150" required placeholder="{{ __('Contoh: IP Public Jakarta') }}" autocomplete="off">
                        </div>
                    @elseif ($jenis === 'sub')
                        <div class="penuh"><label for="s-judul">{{ __('Judul') }} <b>*</b></label><select id="s-judul" name="judul_id" required></select></div>
                        <div class="penuh">
                            <label for="s-induk">{{ __('Induk Sub Judul') }}</label>
                            <select id="s-induk" name="parent_id" aria-describedby="s-petunjuk"></select>
                            <small id="s-petunjuk">{{ __('Pilih bila sub judul ini berada di dalam sub judul lain.') }}</small>
                        </div>
                        <div class="penuh">
                            <label for="s-nama">{{ __('Sub Judul') }} <b>*</b></label>
                            <input id="s-nama" name="sub_judul" maxlength="150" required placeholder="{{ __('Contoh: Blok POP Duren Tiga') }}" autocomplete="off">
                        </div>
                    @elseif ($jenis === 'subnet')
                        <div><label for="n-judul">{{ __('Judul') }} <b>*</b></label><select id="n-judul" name="judul_id" required></select></div>
                        <div><label for="n-sub">{{ __('Sub Judul') }}</label><select id="n-sub" name="subjudul_id"></select></div>
                        <div class="penuh">
                            <label for="n-subnet">Subnet <b>*</b></label>
                            <input id="n-subnet" class="ip-mono" name="subnet" maxlength="50" required placeholder="{{ __('Contoh: 103.10.20.0/29') }}" autocomplete="off">
                        </div>
                        <div class="penuh"><label for="n-ket">{{ __('Keterangan') }}</label><textarea id="n-ket" name="deskripsi" rows="3" maxlength="5000" placeholder="{{ __('Keterangan pemakaian subnet') }}"></textarea></div>
                    @else
                        <div class="penuh"><label for="h-subnet">Subnet <b>*</b></label><select id="h-subnet" name="subnet_id" required></select><small data-range></small></div>
                        <div>
                            <label for="h-ip">IP Address <b>*</b></label>
                            <input id="h-ip" class="ip-mono" name="ip_address" maxlength="45" required placeholder="{{ __('Contoh: 103.10.20.2') }}" autocomplete="off" aria-describedby="h-cek">
                            <small id="h-cek" role="status"></small>
                        </div>
                        <div><label for="h-nama">Hostname <b>*</b></label><input id="h-nama" name="hostname" maxlength="150" required placeholder="{{ __('Contoh: rtr-core-jkt01') }}" autocomplete="off"></div>
                        <div class="penuh"><label for="h-ket">{{ __('Keterangan') }}</label><textarea id="h-ket" name="deskripsi" rows="3" maxlength="5000" placeholder="{{ __('Keterangan pemakaian IP / perangkat') }}"></textarea></div>
                    @endif
                </div>
                <div class="rak-dialog-aksi">
                    <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                    <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
                </div>
            </form>
        </dialog>
    @endforeach

    <dialog class="rak-dialog ip-form" id="dialog-impor" aria-labelledby="judul-impor">
        <div class="rak-dialog-kepala">
            <h2 id="judul-impor">{{ __('Import Hostname') }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <form method="post" action="{{ route('ip-address.impor') }}" enctype="multipart/form-data">
            @csrf
            <div class="rak-isian">
                <div class="penuh"><label for="i-subnet">{{ __('Subnet Tujuan') }} <b>*</b></label><select id="i-subnet" name="subnet_id" required></select></div>
                <div class="penuh">
                    <label for="i-berkas">{{ __('File Excel / CSV') }} <b>*</b></label>
                    <input type="file" id="i-berkas" name="berkas" accept=".xls,.xlsx,.csv" required aria-describedby="i-petunjuk">
                    <small id="i-petunjuk">{{ __('Export phpIPAM atau file dengan kolom ip address, hostname, dan description. Kolom lain diabaikan. Maksimal 5 MB.') }}</small>
                </div>
                <fieldset class="penuh ip-mode">
                    <legend>{{ __('Jika IP sudah terdaftar di subnet ini') }}</legend>
                    <label><input type="radio" name="mode" value="lewati" checked> {{ __('Lewati, data lama tidak diubah') }}</label>
                    <label><input type="radio" name="mode" value="perbarui"> {{ __('Perbarui dengan isi file') }}</label>
                </fieldset>
            </div>
            <div id="hasil-impor" aria-live="polite"></div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru" id="tombol-impor">{{ __('Cek File') }}</button>
                <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    <dialog class="rak-dialog is-detail" id="dialog-host" aria-labelledby="judul-host">
        <div class="rak-dialog-kepala">
            <h2 id="judul-host">{{ __('Detail Hostname') }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <dl class="rak-detail"></dl>
        <div class="rak-dialog-aksi is-kanan">
            <button type="button" class="rak-merah" data-aksi="hapus" data-jenis="host">{{ __('Hapus') }}</button>
            <button type="button" class="rak-biru" data-aksi="ubah" data-jenis="host"><x-ikon nama="sunting" /> {{ __('Ubah') }}</button>
        </div>
    </dialog>

    <dialog class="rak-dialog is-tanya" id="dialog-hapus" aria-labelledby="judul-hapus">
        <span class="rak-seru" aria-hidden="true">!</span>
        <h2 id="judul-hapus"></h2>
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

    @foreach ($ikon as $i)<template data-ikon="{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach
    <script type="application/json" id="data-ip">@json($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
