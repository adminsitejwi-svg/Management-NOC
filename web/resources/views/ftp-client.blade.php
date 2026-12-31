{{-- Data Teknis > FTP Client: pilih akun atau isi server, lalu jelajahi foldernya (js/ftp-client.js). --}}
@extends('layout')

@php
    use App\Services\Ftp\Klien;
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $kata = [
        'Belum ada akun tersimpan. Centang "Simpan akun ini" saat menghubungkan.', 'Hubungkan', 'Menghubungkan...', 'Tersimpan, kosongkan untuk memakainya', 'Ubah', 'Hapus', 'Unduh', 'Ganti nama', 'Pilih', 'Simpan', 'Buat', 'Tutup', 'Berhasil', 'Gagal', 'Tutup pesan',
        'Hapus akun tersimpan?', 'Akun ":a" dihapus dari daftar. File di servernya tidak berubah.', 'Ya, Hapus!', 'Folder Baru', 'Ganti Nama', 'Hapus ":a"?', 'Hapus :n item?',
        'Folder dihapus beserta seluruh isinya.', 'File di server FTP yang dihapus tidak dapat dikembalikan.', ':a folder, :b file (:c)', ':n dipilih', 'Folder ini kosong. Seret file atau folder ke sini untuk mengimport.', 'Tidak ada yang cocok dengan pencarian.',
        'Tampilkan :n lagi', 'Mengimport :n file ke :a', 'Import selesai: :a berhasil', 'Import selesai: :a berhasil, :b gagal', 'Import dibatalkan: :a berhasil', 'Import masih berjalan. Tunggu sampai selesai.', 'Timpa yang sudah ada?', ':a sudah ada di folder ini. Isinya yang bernama sama akan ditimpa.',
        ':a dan :n lainnya', 'Ya, Timpa', 'Hanya file .zip yang bisa diekstrak.', 'Tidak dapat menghubungi server aplikasi.', 'Sesi login berakhir. Muat ulang halaman.', 'Ukuran kiriman melebihi batas server.', 'Terjadi galat di server aplikasi. Coba lagi.', 'Menyiapkan unduhan...', 'Dibatalkan.', 'Info', 'Folder paling atas', 'tautan',
    ];
    $data = [
        'alamat' => route('ftp-client'), 'token' => csrf_token(), 'akun' => $akun, 'sambungan' => $sambungan, 'potongan' => $potongan, 'port' => Klien::PORT,
        'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ];
@endphp

@section('judul', __('FTP Client'))

@push('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/ftp-client.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    <script src="{{ $berkas('js/ftp-client.js') }}" defer></script>
@endpush

@section('isi')
    <div class="rak-dc ft">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="server" /></span>
            <div>
                <h1>{{ __('FTP Client') }}</h1>
                <p>{{ __('Backup dan kelola file di server FTP, FTPS, atau SFTP') }}</p>
            </div>
            @if (auth()->user()->isAdmin() || in_array('data-teknis', auth()->user()->halamanBoleh(), true))
                <a href="{{ route('data-teknis') }}" class="rak-polos rak-kembali"><x-ikon nama="panah-kiri" /> {{ __('Data Teknis') }}</a>
            @endif
        </div>

        @unless (Klien::tersedia('ftp'))
            <p class="ft-peringatan" role="alert">{{ __('Ekstensi FTP di PHP server belum aktif, jadi FTP dan FTPS belum bisa dipakai.') }} {{ __('SFTP tetap bisa dipakai.') }}</p>
        @endunless

        {{-- Belum terhubung: akun tersimpan di kiri, server lain di kanan --}}
        <div class="ft-mulai" id="ft-mulai" hidden>
            <section class="rak-panel" aria-labelledby="judul-akun">
                <h2 id="judul-akun">{{ __('Akun Tersimpan') }}</h2>
                <ul id="ft-akun"></ul>
            </section>
            <section class="rak-panel" aria-labelledby="judul-server">
                <h2 id="judul-server">{{ __('Hubungkan ke Server') }}</h2>
                <form id="ft-form" autocomplete="off" data-tanpa-memuat>
                    <input type="hidden" name="akun_id">
                    <p class="ft-dari" id="ft-dari" hidden><span></span> <button type="button" data-lepas>{{ __('Server lain') }}</button></p>
                    <div class="ft-protokol" role="radiogroup" aria-label="{{ __('Protokol') }}">
                        @foreach (Klien::PROTOKOL as $kode => $nama)
                            <label><input type="radio" name="protokol" value="{{ $kode }}" @checked($kode === (Klien::tersedia('ftp') ? 'ftp' : 'sftp')) @disabled(! Klien::tersedia($kode))><span>{{ $nama }}</span></label>
                        @endforeach
                    </div>
                    <div class="rak-isian">
                        <div class="ft-host"><label for="f-host">{{ __('IP Address / Hostname') }} <b>*</b></label><input id="f-host" name="host" maxlength="255" required spellcheck="false" autocapitalize="off"></div>
                        <div class="ft-port"><label for="f-port">Port</label><input id="f-port" type="number" name="port" min="1" max="65535"></div>
                        <div><label for="f-user">Username</label><input id="f-user" name="username" maxlength="150" autocomplete="off" spellcheck="false" autocapitalize="off"></div>
                        <div><label for="f-sandi">Password</label><input id="f-sandi" type="password" name="password" autocomplete="new-password"></div>
                        <div class="penuh"><label for="f-awal">{{ __('Folder Awal') }}</label><input id="f-awal" name="folder_awal" maxlength="255" spellcheck="false"><small>{{ __('Opsional. Kosong = folder home akun.') }}</small></div>
                    </div>
                    <div class="ft-pilihan">
                        <label id="ft-pasif"><input type="checkbox" name="pasif" value="1" checked> {{ __('Mode pasif (disarankan)') }}</label>
                        <label><input type="checkbox" name="simpan" value="1"> {{ __('Simpan akun ini') }}</label>
                        <input name="nama_akun" maxlength="100" placeholder="{{ __('Nama akun') }}" aria-label="{{ __('Nama akun') }}" hidden>
                    </div>
                    <p class="rak-galat" id="ft-galat" role="alert" hidden></p>
                    <button class="rak-biru" id="ft-sambung"><x-ikon nama="colok" /> <span>{{ __('Hubungkan') }}</span></button>
                    <p class="ft-catatan">{{ __('Password hanya diingat selama Anda login dan terhubung, dalam keadaan terenkripsi. Akun yang disimpan bisa dipakai semua akun yang punya akses ke halaman ini.') }}</p>
                </form>
            </section>
        </div>

        {{-- Terhubung --}}
        <div id="ft-jelajah" hidden>
            <div class="ft-server">
                <span class="ft-titik" aria-hidden="true"></span>
                <p><b id="ft-server"></b><small id="ft-server-info"></small></p>
                <button type="button" class="rak-polos" data-putus><x-ikon nama="colok-putus" /> {{ __('Putuskan') }}</button>
            </div>
            <section class="rak-panel ft-isi" id="ft-lepas" aria-busy="false">
                <div class="ft-alat">
                    <nav id="ft-jejak" aria-label="{{ __('Lokasi folder') }}"></nav>
                    <div>
                        <button type="button" class="rak-polos" data-segar title="{{ __('Muat ulang') }}" aria-label="{{ __('Muat ulang') }}"><x-ikon nama="segar" /></button>
                        <button type="button" class="rak-polos" data-folder-baru><x-ikon nama="folder-tambah" /> {{ __('Folder Baru') }}</button>
                        <details class="ekspor rak-ekspor">
                            <summary class="rak-biru"><x-ikon nama="unggah" /> <span>Import</span> <x-ikon nama="bawah" /></summary>
                            <div>
                                <button type="button" data-import="file"><x-ikon nama="dokumen" /> {{ __('File') }}</button>
                                <button type="button" data-import="folder"><x-ikon nama="folder" /> Folder</button>
                                <button type="button" data-import="zip"><x-ikon nama="lipat" /> {{ __('ZIP (diekstrak)') }}</button>
                            </div>
                        </details>
                    </div>
                </div>
                <div class="ft-saring">
                    <div class="rak-cari"><x-ikon nama="cari" /><input type="search" id="ft-cari" placeholder="{{ __('Cari di folder ini') }}" aria-label="{{ __('Cari di folder ini') }}" autocomplete="off"></div>
                    <span id="ft-info" role="status"></span>
                </div>
                <div id="ft-folder" class="ft-folder"></div>
                <div class="rak-gulir" id="ft-tabel" tabindex="0">
                    <table>
                        <thead><tr>
                            <th scope="col"><input type="checkbox" id="ft-semua" aria-label="{{ __('Pilih semua') }}"></th>
                            @foreach (['nama' => __('Nama'), 'ukuran' => __('Ukuran'), 'waktu' => __('Diubah')] as $k => $t)<th scope="col"><button type="button" data-urut="{{ $k }}">{{ $t }} <x-ikon nama="bawah" /></button></th>@endforeach
                            <th scope="col">{{ __('Izin') }}</th>
                            <th scope="col">{{ __('Aksi') }}</th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <p id="ft-kosong" class="ft-kosong" hidden></p>
                <button type="button" class="rak-polos" id="ft-lagi" hidden></button>
                <div class="ft-terpilih" id="ft-terpilih" hidden>
                    <b></b>
                    <button type="button" class="rak-merah" data-hapus-terpilih><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
                    <button type="button" class="rak-polos" data-batal-pilih>{{ __('Batal') }}</button>
                </div>
                <div class="ft-jatuh" aria-hidden="true"><x-ikon nama="unggah" /> {{ __('Lepaskan untuk mengimport ke folder ini') }}</div>
            </section>
            <input type="file" id="pilih-file" multiple hidden>
            <input type="file" id="pilih-folder" webkitdirectory multiple hidden>
            <input type="file" id="pilih-zip" accept=".zip,application/zip" multiple hidden>
        </div>
    </div>

    <aside class="ft-antre rak-dc" id="ft-antre" aria-label="Import" hidden>
        <div><b role="status"></b><button type="button" class="rak-polos" data-stop>{{ __('Batalkan') }}</button><button type="button" data-tutup-antre aria-label="{{ __('Tutup') }}" hidden><x-ikon nama="silang" /></button></div>
        <progress max="100" value="0" aria-label="Import"></progress>
        <p><span></span><span></span></p>
        <ul></ul>
    </aside>

    <dialog class="rak-dialog is-tanya" id="ft-tanya" aria-labelledby="judul-tanya">
        <form method="dialog">
            <span class="rak-seru" aria-hidden="true">!</span>
            <h2 id="judul-tanya"></h2>
            <p></p>
            <div class="rak-isian"><div class="penuh"><input name="isian" maxlength="200" autocomplete="off" spellcheck="false" aria-labelledby="judul-tanya"></div></div>
            <div class="rak-dialog-aksi"><button value="ya"></button><button type="button" class="rak-abu" data-batal>{{ __('Batal') }}</button></div>
        </form>
    </dialog>

    @foreach (['server', 'folder', 'sunting', 'sampah', 'unduh', 'rumah', 'centang', 'segitiga', 'info', 'silang'] as $i)<template data-ikon="{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach
    <script type="application/json" id="data-ftp">@json($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
