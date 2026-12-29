@extends('pemantauan.kerangka', [
    'isi' => [
        'alamat' => ['tambah' => route('pemantauan.tambah', ['pt' => $pt])],
        'device' => $device, 'judul' => $judul, 'namaPt' => App\Services\Pemantauan\Judul::PT[$pt], 'judulEkspor' => App\Services\Pemantauan\Judul::PT[$pt],
        'bucket' => [App\Services\Pemantauan\Sensor::DETIK / App\Services\Pemantauan\Sensor::BUCKET, App\Services\Pemantauan\Sensor::BUCKET],
    ],
    'kata' => ['Pilih minimal satu device.', 'Tambah Device',
        'Belum ada device di sini.', 'Belum ada judul. Buat judul dulu, lalu sub judul dan device bisa ditambahkan di dalamnya.', 
        'Judul / Sub Judul', 'Vendor / Model', 'Terakhir di-poll', 'Pesan terakhir', 'Detail lengkap', 'Semua', 'Memuat sensor...', 'Tidak ada sensor yang cocok.',
        'Belum ada data sensor. Klik Baca sekarang untuk membaca perangkat ini.', 'Data sensor gagal dimuat. Muat ulang halaman ini.', 'Buka halaman sensor', 'Grafik 24 jam terakhir',],
])

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $namaPt = App\Services\Pemantauan\Judul::PT[$pt];
@endphp

@section('judul', $namaPt)

@push('kepala')
    <script src="{{ $berkas('js/grafik-garis.js') }}" defer></script>
    <script src="{{ $berkas('js/pohon-judul.js') }}" defer></script>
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

    @include('pemantauan._dialog_judul', [
        'perusahaan' => $namaPt, 'aksi' => route('pemantauan.tempatkan', $pt), 'isian' => 'device',
        'baris' => array_map(fn ($d) => [$d['id'], $d['hostname'], $d['ip'], $d['tempat'] ?: __('Belum ditentukan PT-nya')], $semua),
        'teks' => [
            'judul' => __('Pilih Device'), 'label' => __('Device terdaftar'), 'cari' => __('Cari hostname, IP, atau PT...'),
            'kosong' => __('Belum ada device terdaftar. Tambahkan lewat tombol Tambah Device.'),
            'catatan' => __('Satu device hanya berada di satu tempat: device yang sudah punya tempat akan dipindahkan.'),
            'hapus' => __('Hanya bisa bila sudah tidak berisi sub judul dan device.'),
        ],
    ])
@endsection
