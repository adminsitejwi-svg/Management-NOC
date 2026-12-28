@extends('pemantauan.kerangka', [
    'isi' => [
        'device' => $device, 'judul' => $judul, 'namaPt' => App\Services\Pemantauan\Judul::PT[$pt], 'judulEkspor' => App\Services\Pemantauan\Judul::PT[$pt],
        'bucket' => [App\Services\Pemantauan\Sensor::DETIK / App\Services\Pemantauan\Sensor::BUCKET, App\Services\Pemantauan\Sensor::BUCKET],
    ],
    'kata' => ['Pilih minimal satu device.', 'Ubah', 'Daftar Judul', 'Daftar Sub Judul', ':n sub judul', 'Tambah Device', 'Tambah Judul', 'Tambah Sub Judul', 'Ubah Judul', 'Ubah Sub Judul', 'Judul', 'Sub Judul',
        'Belum ada device di sini.', 'Belum ada judul. Buat judul dulu, lalu sub judul dan device bisa ditambahkan di dalamnya.', 
        'Judul / Sub Judul', 'Vendor / Model', 'Terakhir di-poll', 'Pesan terakhir', 'Detail lengkap', 'Semua', 'Memuat sensor...', 'Tidak ada sensor yang cocok.',
        'Belum ada data sensor. Klik Baca sekarang untuk membaca perangkat ini.', 'Data sensor gagal dimuat. Muat ulang halaman ini.', 'Buka halaman sensor', 'Grafik 24 jam terakhir',
        'Langsung di bawah Judul', 'Pilih Judul dulu', 'Tanpa Sub Judul', 'Pilih Judul', 'Buka atau tutup isi :nama'],
])

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $namaPt = App\Services\Pemantauan\Judul::PT[$pt];
@endphp

@section('judul', $namaPt)

@push('kepala')
    <script src="{{ $berkas('js/grafik-garis.js') }}" defer></script>
    <script src="{{ $berkas('js/pemantauan-pt.js') }}" defer></script>
@endpush

@section('pantau')
    <header class="pengguna-judul">
        <span class="ikon-bulat"><x-ikon nama="gedung" /></span>
        <div>
            <h1>{{ $namaPt }}</h1>
            <p class="redup">{{ __('Perangkat dan sensor SNMP per judul dan sub judul') }}</p>
        </div>
        <div class="pantau-tombol">
            <button type="button" class="tombol" data-aksi="judul-baru"><x-ikon nama="folder-tambah" /> {{ __('Tambah Judul') }}</button>
            <button type="button" class="tombol" data-aksi="sub-baru"><x-ikon nama="folder-tambah" /> {{ __('Tambah Sub Judul') }}</button>
            <button type="button" class="tombol tombol-utama" data-aksi="device-baru"><x-ikon nama="tambah" /> {{ __('Tambah Device') }}</button>
        </div>
    </header>

    @include('pemantauan._ringkasan')

    <div class="pantau-dua">
        <aside class="pengguna-kartu pantau-pohon" aria-label="{{ __('Judul & Sub Judul') }}">
            <h2>{{ __('Judul & Sub Judul') }}</h2>
            <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="cari-pohon" placeholder="{{ __('Cari judul / device...') }}" aria-label="{{ __('Cari judul / device...') }}" autocomplete="off"></label>
            <div class="pohon" id="pohon"></div>
        </aside>

        <section class="pengguna-kartu pantau-isi" aria-label="{{ __('Data Device') }}">
            <header class="pantau-kop">
                <h2 id="judul-pilihan" tabindex="-1"></h2>
                <div class="pengguna-atur pantau-atur" id="alat-daftar">
                    <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="cari" placeholder="{{ __('Cari hostname, IP, model...') }}" aria-label="{{ __('Cari device') }}" autocomplete="off"></label>
                    <button type="button" class="tombol" data-aksi="pilih-device"><x-ikon nama="centang" /> {{ __('Pilih Device') }}</button>
                    @include('pemantauan._ekspor')
                </div>
            </header>

            <div id="daftar-judul"></div>

            <div id="wadah-tabel" hidden>
                <div class="pengguna-atur"><select class="pilih" id="jumlah" aria-label="{{ __('Jumlah baris per halaman') }}">
                    @foreach ([20, 50, 100] as $n)<option>{{ $n }}</option>@endforeach
                </select></div>
                @include('pemantauan._tabel')
            </div>

            <div id="panel-device" hidden>
                <div id="rincian-device"></div>
                <div class="sensor-atur">
                    <div class="sensor-chip" id="sensor-chip" role="group" aria-label="{{ __('Saring menurut status') }}"></div>
                    <div class="pengguna-atur pantau-atur">
                        <select class="pilih" id="sensor-jumlah" aria-label="{{ __('Jumlah baris per halaman') }}">
                            @foreach ([20, 50, 100] as $n)<option>{{ $n }}</option>@endforeach
                        </select>
                        <select class="pilih" id="sensor-jenis" aria-label="{{ __('Jenis sensor') }}" hidden>
                            <option value="">{{ __('Semua sensor') }}</option>
                            <option value="tanpa">{{ __('Tanpa sesi PPPoE pelanggan') }}</option>
                            <option value="hanya">{{ __('Hanya sesi PPPoE pelanggan') }}</option>
                        </select>
                        <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="sensor-cari" placeholder="{{ __('Cari sensor / interface...') }}" aria-label="{{ __('Cari sensor') }}" autocomplete="off"></label>
                    </div>
                </div>
                <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel sensor') }}">
                    <table class="tabel-sensor" id="tabel-sensor">
                        <colgroup><col style="width:64px"><col><col style="width:84px"><col style="width:15%"><col style="width:236px"></colgroup>
                        <thead><tr>
                            <th scope="col"><button type="button" data-urut="pos">Pos <x-ikon nama="bawah" /></button></th>
                            <th scope="col"><button type="button" data-urut="nama">Sensor <x-ikon nama="bawah" /></button></th>
                            <th scope="col"><button type="button" data-urut="status">Status <x-ikon nama="bawah" /></button></th>
                            <th scope="col">Message</th>
                            <th scope="col"><button type="button" data-urut="nilai" title="{{ __('Grafik 24 jam terakhir') }}">Graph <x-ikon nama="bawah" /></button></th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="tabel-kaki">
                    <span id="sensor-info" role="status"></span>
                    <button type="button" class="tautan" data-sensor-halaman="-1"><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
                    <button type="button" class="tautan" data-sensor-halaman="1">{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
                </div>
            </div>

            <p class="pantau-catatan"><x-ikon nama="info" /><span>{{ __('Status device diperbarui otomatis selama halaman ini terbuka.') }} <span data-dicek></span></span></p>
        </section>
    </div>

    <dialog class="dialog dialog-akses dialog-sempit" id="dialog-judul" aria-labelledby="nama-dialog-judul">
        <form method="post">
            @csrf
            <input type="hidden" name="_method" value="post"><input type="hidden" name="parent_id">
            <header><h2 id="nama-dialog-judul"></h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
            <div class="dialog-isi">
                <label>{{ __('Perusahaan') }}<input value="{{ $namaPt }}" readonly tabindex="-1"></label>
                <label data-sub>{{ __('Judul') }}<select data-judul></select></label>
                <label data-sub>{{ __('Induk Sub Judul') }}<select data-subjudul></select><small class="redup">{{ __('Pilih bila sub judul ini berada di dalam sub judul lain.') }}</small></label>
                <label><span data-label></span><input name="nama" required maxlength="150" autocomplete="off"></label>
            </div>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">{{ __('Simpan') }}</button></div>
        </form>
    </dialog>

    <dialog class="dialog" id="dialog-hapus-judul" aria-labelledby="judul-hapus-judul">
        <form method="post">
            @csrf
            @method('delete')
            <h2 id="judul-hapus-judul">{{ __('Hapus judul?') }}</h2>
            <p><strong></strong><br>{{ __('Hanya bisa bila sudah tidak berisi sub judul dan device.') }}</p>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup autofocus>{{ __('Batal') }}</button><button class="tombol tombol-bahaya">{{ __('Ya, hapus') }}</button></div>
        </form>
    </dialog>

    <dialog class="dialog dialog-akses" id="dialog-pilih" aria-labelledby="judul-pilih">
        <form method="post" action="{{ route('pemantauan.tempatkan', $pt) }}">
            @csrf
            <input type="hidden" name="judul_id">
            <header><h2 id="judul-pilih">{{ __('Pilih Device') }}</h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
            <div class="dialog-isi">
                <div class="dua">
                    <label>{{ __('Judul') }}<select data-judul required></select></label>
                    <label>{{ __('Sub Judul') }}<select data-subjudul></select></label>
                </div>
                <label>{{ __('Device terdaftar') }}<input type="search" data-cari placeholder="{{ __('Cari hostname, IP, atau PT...') }}" autocomplete="off"></label>
                <div class="pilih-device">
                    @forelse ($semua as $d)
                        <label><input type="checkbox" name="device[]" value="{{ $d['id'] }}"><span><strong>{{ $d['hostname'] }}</strong> ({{ $d['ip'] }})<small>{{ $d['tempat'] ?: __('Belum ditentukan PT-nya') }}</small></span></label>
                    @empty
                        <p class="redup">{{ __('Belum ada device terdaftar. Tambahkan lewat tombol Tambah Device.') }}</p>
                    @endforelse
                </div>
                <small class="redup">{{ __('Satu device hanya berada di satu tempat: device yang sudah punya tempat akan dipindahkan.') }}</small>
            </div>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">{{ __('Simpan') }}</button></div>
        </form>
    </dialog>
@endsection
