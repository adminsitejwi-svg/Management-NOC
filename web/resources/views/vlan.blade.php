{{-- Data Teknis > Data VLAN: kartu VLAN per lokasi / POP; tambah, ubah, lihat, dan hapus lewat pop up (js/vlan.js). --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $jenis = \App\Http\Controllers\VlanController::JENIS;
    $kata = [
        ':n VLAN', ':n perangkat', '+:n perangkat lagi', 'Belum ada mapping perangkat.', 'Aktif', 'Non Aktif', 'Semua', 'Semua Lokasi / POP', 'Lihat', 'Ubah', 'Hapus',
        'Belum ada data VLAN. Klik Tambah VLAN untuk mengisi yang pertama.', 'Tidak ada yang cocok dengan pencarian.', 'Menampilkan :a - :b dari :n data', 'Sebelumnya', 'Selanjutnya',
        'No', 'Nama VLAN', 'Jenis Layanan', 'Lokasi / POP', 'Status', 'Mapping Perangkat', 'Keterangan', 'Dibuat', 'Nama Perangkat', 'Perangkat :n',
        '":x" beserta mapping perangkatnya akan dihapus dan tidak dapat dikembalikan.', 'VLAN :a sudah ada di :b.', 'Tidak ada data yang bisa diexport.', ':n baris disalin.', 'Data gagal disalin.', 'Data VLAN',
    ];
    $data = [
        'alamat' => route('vlan'), 'vlan' => $vlan, 'jenis' => $jenis, 'lama' => $lama, 'pesan' => $lama ? $errors->first() : null,
        'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ];
    $ekspor = ['salin' => ['salin', 'Copy'], 'csv' => ['daftar', 'Export CSV'], 'xlsx' => ['kisi', 'Export Excel'], 'pdf' => ['dokumen', 'Export PDF']];
@endphp

@section('judul', __('Data VLAN'))

@push('kepala')
    @foreach (['css/pemantauan.css', 'css/rak-dc.css', 'css/vlan.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    @foreach (['js/ekspor.js', 'js/vlan.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
@endpush

@section('isi')
    <div class="rak-dc vl">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="jaringan" /></span>
            <div>
                <h1>{{ __('Data VLAN') }}</h1>
                <p>{{ __('Daftar VLAN per lokasi / POP beserta mapping perangkatnya') }}</p>
            </div>
            <div class="vl-tombol">
                @if (auth()->user()->isAdmin() || in_array('data-teknis', auth()->user()->halamanBoleh(), true))
                    <a href="{{ route('data-teknis') }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Data Teknis') }}</a>
                @endif
                <button type="button" class="rak-biru" data-tambah><x-ikon nama="tambah" /> {{ __('Tambah VLAN') }}</button>
            </div>
        </div>

        <div class="vl-jenis" id="vl-jenis" role="group" aria-label="{{ __('Jenis Layanan') }}"></div>

        <div class="vl-saring">
            <div class="rak-cari"><x-ikon nama="cari" /><input type="search" id="vl-cari" placeholder="{{ __('Cari VLAN, perangkat, port...') }}" aria-label="{{ __('Cari VLAN, perangkat, port...') }}" autocomplete="off"></div>
            <select class="rak-pilih" id="vl-lokasi" aria-label="{{ __('Lokasi / POP') }}"></select>
            <select class="rak-pilih" id="vl-status" aria-label="{{ __('Status') }}">
                <option value="">{{ __('Semua Status') }}</option>
                @foreach (\App\Http\Controllers\VlanController::STATUS as $s)<option value="{{ $s }}">{{ __($s) }}</option>@endforeach
            </select>
            <button type="button" class="rak-polos" id="vl-reset"><x-ikon nama="segar" /> Reset</button>
            <details class="ekspor rak-ekspor">
                <summary class="rak-polos"><x-ikon nama="unduh" /> <span>Export</span> <x-ikon nama="bawah" /></summary>
                <div>
                    @foreach ($ekspor as $cara => [$ikon, $teks])
                        <button type="button" data-ekspor="{{ $cara }}"><x-ikon :nama="$ikon" /> {{ $teks }}</button>
                    @endforeach
                </div>
            </details>
        </div>
        <p class="vl-kabar" id="vl-kabar" role="status"></p>

        <div id="vl-isi"></div>
        <div class="rak-kaki vl-kaki">
            <label>{{ __('Tampilkan') }}
                <select class="rak-pilih" id="vl-per">@foreach ([12, 24, 48, 96] as $n)<option @selected($n === 24)>{{ $n }}</option>@endforeach<option value="0">{{ __('Semua') }}</option></select>
            </label>
            <span id="vl-info"></span>
            <nav id="vl-hal" aria-label="{{ __('Halaman') }}"></nav>
        </div>
    </div>

    <dialog class="rak-dialog vl-form" id="form-vlan" aria-labelledby="judul-form-vlan">
        <div class="rak-dialog-kepala">
            <h2 id="judul-form-vlan" data-baru="{{ __('Tambah VLAN') }}" data-edit="{{ __('Edit VLAN') }}"></h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <form method="post">
            @csrf
            <input type="hidden" name="_method" value="post">
            <input type="hidden" name="id">
            <p class="vl-pesan" id="vl-pesan" role="alert" hidden></p>
            <div class="rak-isian">
                <div>
                    <label for="v-id">VLAN ID <b>*</b></label>
                    <input id="v-id" type="number" name="vlan_id" min="1" max="4094" required placeholder="1 - 4094" aria-describedby="v-cek">
                    <small id="v-cek" class="vl-salah" role="status"></small>
                </div>
                <div><label for="v-nama">{{ __('Nama VLAN') }} <b>*</b></label><input id="v-nama" name="nama_vlan" maxlength="150" required autocomplete="off"></div>
                <div>
                    <label for="v-jenis">{{ __('Jenis Layanan') }} <b>*</b></label>
                    @include('vlan-pilihan', ['id' => 'v-jenis', 'nama' => 'jenis_layanan', 'opsi' => $jenis, 'kosong' => __('-- Pilih Jenis Layanan --'), 'maks' => 100, 'wajib' => true])
                </div>
                <div>
                    <label for="v-lokasi">{{ __('Lokasi / POP') }} <b>*</b></label>
                    <input id="v-lokasi" name="lokasi_pop" maxlength="150" required autocomplete="off" list="vl-daftar-lokasi">
                    <datalist id="vl-daftar-lokasi"></datalist>
                </div>
                <div>
                    <label for="v-status">{{ __('Status') }} <b>*</b></label>
                    <select id="v-status" name="status" required>@foreach (\App\Http\Controllers\VlanController::STATUS as $s)<option value="{{ $s }}">{{ __($s) }}</option>@endforeach</select>
                </div>
                <div class="penuh"><label for="v-ket">{{ __('Keterangan') }}</label><textarea id="v-ket" name="keterangan" rows="2" maxlength="5000" placeholder="{{ __('Masukkan keterangan') }}"></textarea></div>
            </div>
            <div class="vl-perangkat-judul">
                <h3>{{ __('Mapping Perangkat') }} <span id="vl-jumlah-perangkat">0</span></h3>
                <button type="button" class="rak-polos" data-tambah-perangkat><x-ikon nama="tambah" /> {{ __('Tambah Perangkat') }}</button>
            </div>
            <div id="vl-perangkat"></div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
            </div>
        </form>
    </dialog>

    {{-- Satu baris mapping perangkat; # diganti nomor barisnya --}}
    <template id="vl-baris">
        <fieldset class="vl-baris">
            <legend></legend>
            <button type="button" class="vl-buang" data-buang title="{{ __('Hapus') }}" aria-label="{{ __('Hapus') }}"><x-ikon nama="sampah" /></button>
            <div class="rak-isian">
                <div><label for="p#-nama">{{ __('Nama Perangkat') }} <b>*</b></label><input id="p#-nama" name="perangkat[#][nama_perangkat]" maxlength="150" required autocomplete="off"></div>
                <div><label for="p#-vendor">Vendor</label>@include('vlan-pilihan', ['id' => 'p#-vendor', 'nama' => 'perangkat[#][vendor]', 'opsi' => \App\Http\Controllers\VlanController::VENDOR, 'kosong' => __('-- Pilih Vendor --'), 'maks' => 100, 'wajib' => false])</div>
                <div><label for="p#-port">Interface / Port</label><input id="p#-port" name="perangkat[#][interface_port]" maxlength="150" autocomplete="off"></div>
                <div><label for="p#-mode">Mode Port</label>@include('vlan-pilihan', ['id' => 'p#-mode', 'nama' => 'perangkat[#][mode_port]', 'opsi' => \App\Http\Controllers\VlanController::MODE, 'kosong' => __('-- Pilih Mode Port --'), 'maks' => 50, 'wajib' => false])</div>
                <div class="penuh"><label for="p#-ket">{{ __('Keterangan') }}</label><input id="p#-ket" name="perangkat[#][keterangan]" maxlength="5000" placeholder="{{ __('Masukkan keterangan') }}" autocomplete="off"></div>
            </div>
        </fieldset>
    </template>

    <dialog class="rak-dialog vl-lihat" id="lihat-vlan" aria-labelledby="judul-lihat">
        <div class="rak-dialog-kepala">
            <h2 id="judul-lihat"></h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <div id="isi-lihat"></div>
        <div class="rak-dialog-aksi is-kanan">
            <button type="button" class="rak-merah" data-aksi="hapus">{{ __('Hapus') }}</button>
            <button type="button" class="rak-biru" data-aksi="ubah"><x-ikon nama="sunting" /> {{ __('Ubah') }}</button>
        </div>
    </dialog>

    <dialog class="rak-dialog is-tanya" id="hapus-vlan" aria-labelledby="judul-hapus">
        <span class="rak-seru" aria-hidden="true">!</span>
        <h2 id="judul-hapus">{{ __('Hapus Data VLAN?') }}</h2>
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

    @foreach (['sunting', 'sampah', 'mata', 'ruter', 'gedung'] as $i)<template data-ikon="{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach
    <script type="application/json" id="data-vlan">@json($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
