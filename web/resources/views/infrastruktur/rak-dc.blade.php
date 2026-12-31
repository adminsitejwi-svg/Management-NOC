{{-- Data Rak DC: Data Center | Data Rak, Data Perangkat | Visual Rak. Isinya digambar js/rak-dc.js. --}}
@extends('infrastruktur.kerangka')

@section('judul', 'Data Rak DC')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $ekspor = ['salin' => ['dokumen', __('Salin')], 'csv' => ['dokumen', 'Export CSV'], 'xlsx' => ['papan', 'Export Excel'], 'pdf' => ['unduh', 'Export PDF']];
    // [nama kolom, label, wajib, lebar penuh, atribut]
    $form = [
        'dc' => ['Data Center', [
            ['kode_dc', 'Kode DC', false, false, ['readonly' => true, 'tabindex' => -1]],
            ['nama_dc', 'Nama DC', true, false, ['maxlength' => 150]],
            ['gedung', 'Gedung', false, false, ['maxlength' => 100]],
            ['lantai', 'Lantai', false, false, ['maxlength' => 50]],
            ['pic', 'PIC', false, false, ['maxlength' => 150]],
            ['kontak', 'Kontak', false, false, ['maxlength' => 30]],
            ['status', 'Status', true, true, []],
            ['alamat', 'Alamat', false, true, []],
            ['keterangan', 'Keterangan', false, true, []],
        ]],
        'rak' => ['Rak', [
            ['data_center_id', 'Data Center', true, true, []],
            ['kode_rak', 'Kode Rak', true, false, ['maxlength' => 50]],
            ['nama_rak', 'Nama Rak', true, false, ['maxlength' => 100]],
            ['ukuran_u', 'Ukuran (U)', true, false, ['type' => 'number', 'min' => 1, 'max' => 999.99, 'step' => 0.01, 'placeholder' => 42]],
            ['tinggi_cm', 'Tinggi (cm)', false, false, ['type' => 'number', 'min' => 0, 'step' => 0.01]],
            ['lebar_cm', 'Lebar (cm)', false, false, ['type' => 'number', 'min' => 0, 'step' => 0.01]],
            ['kedalaman_cm', 'Kedalaman (cm)', false, false, ['type' => 'number', 'min' => 0, 'step' => 0.01]],
            ['lokasi_rak', 'Lokasi Rak', false, false, ['maxlength' => 150]],
            ['kapasitas_listrik', 'Kapasitas Listrik', false, false, ['maxlength' => 50, 'placeholder' => __('contoh: 16A / 3.5 kW')]],
            ['status', 'Status', true, true, []],
            ['keterangan', 'Keterangan', false, true, []],
        ]],
        'perangkat' => ['Perangkat', [
            ['data_center_id', 'Data Center', true, false, []],
            ['data_rak_id', 'Rak', true, false, []],
            ['ukuran_u', 'Ukuran (U)', true, false, ['type' => 'number', 'min' => 0.01, 'max' => 999.99, 'step' => 0.01]],
            ['posisi_u', 'Posisi U (paling bawah)', false, false, ['type' => 'number', 'min' => 1, 'max' => 999.99, 'step' => 0.01, 'placeholder' => __('Kosongkan jika belum ditempatkan')]],
            ['kode_perangkat', 'Kode Perangkat', true, false, ['maxlength' => 50]],
            ['nama_perangkat', 'Nama Perangkat', true, false, ['maxlength' => 150]],
            ['jenis_perangkat', 'Jenis Perangkat', true, false, ['maxlength' => 100]],
            ['merk', 'Merk', false, false, ['maxlength' => 100]],
            ['model', 'Model', false, false, ['maxlength' => 100]],
            ['serial_number', 'Serial Number', false, false, ['maxlength' => 150]],
            ['ip_address', 'IP Address', false, false, ['maxlength' => 45]],
            ['mac_address', 'MAC Address', false, false, ['maxlength' => 17, 'placeholder' => 'AA:BB:CC:DD:EE:FF']],
            ['tanggal_pasang', 'Tanggal Pasang', false, true, ['type' => 'date']],
            ['status', 'Status', true, true, []],
            ['keterangan', 'Keterangan', false, true, []],
        ]],
    ];
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/rak-dc.css') }}">
    <script src="{{ $berkas('js/ekspor.js') }}" defer></script>
    <script src="{{ $berkas('js/rak-dc.js') }}" defer></script>
@endpush

@section('infrastruktur')
    <div class="rak-dc">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="server" /></span>
            <h1>Data Rak DC</h1>
            <a class="rak-polos rak-kembali" href="{{ route('kartu-infrastruktur') }}"><x-ikon nama="panah-kiri" /> {{ __('Infrastructure') }}</a>
        </div>

        <div class="rak-dash">
            <section class="rak-panel">
                <div class="rak-judul">
                    <div>
                        <h2>Data Center</h2>
                        <p>{{ __('Ringkasan Data Rak DC') }}</p>
                    </div>
                    <div class="rak-tombol">
                        <div class="dc-aksi" id="dc-aksi" hidden>
                            <button type="button" data-aksi="lihat" title="{{ __('Lihat Data Center') }}" aria-label="{{ __('Lihat Data Center') }}"><x-ikon nama="mata" /></button>
                            <button type="button" data-aksi="ubah" title="{{ __('Edit Data Center') }}" aria-label="{{ __('Edit Data Center') }}"><x-ikon nama="sunting" /></button>
                            <button type="button" data-aksi="hapus" class="is-hapus" title="{{ __('Hapus Data Center') }}" aria-label="{{ __('Hapus Data Center') }}"><x-ikon nama="sampah" /></button>
                        </div>
                        <button type="button" class="rak-biru" data-tambah="dc"><x-ikon nama="tambah" /> {{ __('Tambah') }}</button>
                    </div>
                </div>
                <div class="rak-saring">
                    <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari-semua" autocomplete="off" placeholder="{{ __('Cari kode, nama, IP, SN...') }}" aria-label="{{ __('Cari kode, nama, IP, SN...') }}"></label>
                    <button type="button" class="rak-polos" id="rak-reset"><x-ikon nama="segar" /> Reset</button>
                </div>
                <div class="dc-pils" id="dc-pils"></div>
            </section>

            @foreach (['rak' => 'Data Rak', 'perangkat' => 'Data Perangkat'] as $jenis => $judul)
                <section class="rak-panel {{ $jenis === 'rak' ? 'is-atas' : 'is-gulir' }}" id="panel-{{ $jenis }}">
                    <div class="rak-judul">
                        <h2>{{ $judul }}</h2>
                        @if ($jenis === 'perangkat')
                            <button type="button" class="rak-biru" data-tambah="perangkat"><x-ikon nama="tambah" /> {{ __('Tambah') }}</button>
                    </div>
                    <div class="rak-alat">
                        <select id="per-perangkat" class="rak-pilih" aria-label="{{ __('Jumlah baris per halaman') }}">
                            @foreach ([5, 10, 15, 25, 50] as $n)
                                <option @selected($n === 10)>{{ $n }}</option>
                            @endforeach
                            <option value="0">{{ __('Semua') }}</option>
                        </select>
                        @endif
                        <div class="rak-tombol">
                            <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari-{{ $jenis }}" autocomplete="off" placeholder="{{ __('Cari data...') }}" aria-label="{{ __('Cari data...') }} {{ $judul }}"></label>
                            <details class="ekspor rak-ekspor">
                                <summary class="rak-polos" title="Export"><x-ikon nama="unduh" /> <span>Export</span> <x-ikon nama="bawah" /></summary>
                                <div>
                                    @foreach ($ekspor as $cara => [$ikon, $teks])
                                        <button type="button" data-ekspor="{{ $cara }}" data-tabel="{{ $jenis }}"><x-ikon :nama="$ikon" /> {{ $teks }}</button>
                                    @endforeach
                                </div>
                            </details>
                            @if ($jenis === 'rak')
                                <button type="button" class="rak-biru" data-tambah="rak" title="{{ __('Tambah Rak') }}"><x-ikon nama="tambah" /> <span>{{ __('Tambah') }}</span></button>
                            @endif
                        </div>
                    </div>
                    <div class="rak-gulir" tabindex="0" role="region" aria-label="{{ $judul }}"><table id="tabel-{{ $jenis }}"><thead><tr></tr></thead><tbody></tbody></table></div>
                    <div class="rak-kaki"><span data-info role="status"></span><nav data-halaman aria-label="{{ __('Halaman') }} {{ $judul }}"></nav></div>
                </section>
            @endforeach

            <section class="rak-panel is-gulir" id="panel-visual">
                <div class="rak-judul" id="judul-visual">
                    <h2>{{ __('Visual Rak') }}</h2>
                    <div class="rk-dc" id="rk-dc"></div>
                </div>
                @if ($warna->isNotEmpty())
                    <div class="rk-legenda">
                        @foreach ($warna as [$nama, $w])
                            <span style="--c:{{ $w }}"><i></i>{{ $nama }}</span>
                        @endforeach
                        <span>{{ __('Klik U kosong untuk menambah perangkat, klik perangkat untuk detail.') }}</span>
                    </div>
                @endif
                <div id="rk-area"></div>
            </section>
        </div>
    </div>

    @foreach ($form as $jenis => [$nama, $kolom])
        <dialog class="rak-dialog" id="dialog-{{ $jenis }}" aria-labelledby="judul-{{ $jenis }}">
            <div class="rak-dialog-kepala">
                <h2 id="judul-{{ $jenis }}"></h2>
                <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
            </div>
            <form method="post">
                @csrf
                <input type="hidden" name="_method" value="post">
                <div class="rak-isian">
                    @foreach ($kolom as [$n, $label, $wajib, $penuh, $atribut])
                        <div @class(['penuh' => $penuh])>
                            <label for="{{ $jenis }}-{{ $n }}">{{ __($label) }} @if ($wajib)<b>*</b>@endif</label>
                            @php($umum = new Illuminate\View\ComponentAttributeBag(['id' => "{$jenis}-{$n}", 'name' => $n, 'required' => $wajib] + $atribut))
                            @if (in_array($n, ['status', 'data_center_id', 'data_rak_id'], true))
                                <select {{ $umum }}>
                                    @if ($n === 'status')
                                        <option value="1">{{ __('Aktif') }}</option>
                                        <option value="0">{{ __('Nonaktif') }}</option>
                                    @elseif ($n === 'data_center_id')
                                        <option value="">{{ __('-- Pilih Data Center --') }}</option>
                                        @foreach ($dc as $d)
                                            <option value="{{ $d['id'] }}">{{ $d['kode_dc'] }} - {{ $d['nama_dc'] }}{{ $d['status'] ? '' : ' ('.__('Nonaktif').')' }}</option>
                                        @endforeach
                                    @endif
                                </select>
                            @elseif (in_array($n, ['alamat', 'keterangan'], true))
                                <textarea rows="2" maxlength="5000" {{ $umum }}></textarea>
                            @else
                                <input autocomplete="off" {{ $umum }}>
                            @endif
                            @if ($n === 'kode_dc')
                                <small>{{ __('Otomatis (DC001, DC002, ...), tidak bisa diisi manual.') }}</small>
                            @endif
                        </div>
                        @if ($n === 'posisi_u')
                            <small class="penuh" id="sisa-u" role="status"></small>
                        @endif
                    @endforeach
                </div>
                <div class="rak-dialog-aksi">
                    <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                    <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
                </div>
            </form>
        </dialog>
    @endforeach

    <dialog class="rak-dialog is-detail" id="dialog-detail" aria-labelledby="judul-detail">
        <div class="rak-dialog-kepala">
            <h2 id="judul-detail"></h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <dl class="rak-detail" id="isi-detail"></dl>
        <div class="rak-dialog-aksi is-kanan">
            <button type="button" class="rak-merah" data-aksi="hapus">{{ __('Hapus') }}</button>
            <button type="button" class="rak-biru" data-aksi="ubah">Edit</button>
            <button type="button" class="rak-abu" data-tutup>{{ __('Tutup') }}</button>
        </div>
    </dialog>

    {{-- Tanpa form = peringatan saja. --}}
    <dialog class="rak-dialog is-tanya" id="dialog-tanya" aria-labelledby="judul-tanya">
        <span class="rak-seru" aria-hidden="true">!</span>
        <h2 id="judul-tanya"></h2>
        <p></p>
        <form method="post">
            @csrf
            @method('delete')
            <div class="rak-dialog-aksi">
                <button class="rak-merah" data-ya>{{ __('Ya, Hapus!') }}</button>
                <button type="button" class="rak-abu" data-tutup autofocus></button>
            </div>
        </form>
    </dialog>

    @foreach (['mata', 'sunting', 'sampah', 'gedung', 'bawah', 'server'] as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach

    <script type="application/json" id="data-rak">{!! json_encode([
        'alamat' => route('infrastruktur'),
        'dc' => $dc, 'rak' => $rak, 'perangkat' => $perangkat, 'warna' => $warna, 'palet' => $palet, 'portal' => $portal, 'kodeBaru' => $kodeBaru, 'lama' => session('form_lama'),
        'kata' => collect(['Aksi', 'Nama', 'Kode', 'Kapasitas yang Dipakai', 'Ukuran', 'Tinggi', 'Lebar', 'Kedalaman', 'Lokasi Rak', 'Kapasitas Listrik', 'Jumlah Perangkat', 'Keterangan',
            'Rak', 'Posisi', 'Nama Perangkat', 'Jenis', 'Tanggal Pasang', 'Aktif', 'Nonaktif', 'Belum ditempatkan', 'Hapus', 'Lihat', 'Kode DC', 'Nama DC', 'Gedung', 'Lantai',
            'Kontak', 'Alamat', 'Dibuat', 'Kode Rak', 'Nama Rak', 'Kode Perangkat', 'Perangkat', 'Tambah :x', 'Detail :x', 'Hapus :x?', ':x akan dihapus dan tidak dapat dikembalikan.',
            'Batal', 'Belum Bisa', 'Tambahkan Data Center lebih dulu.', 'Tambahkan Rak lebih dulu.', 'Data Kosong', 'Tidak ada data yang bisa diexport.', 'Data disalin', ':n baris disalin.', 'Data gagal disalin.',
            '-- Pilih Data Center dulu --', '-- Pilih Rak --', 'Data Center ini belum punya rak', 'Tinggi rak :u.', 'U kosong: :x', 'Rak sudah penuh.', 'Sebelumnya', 'Selanjutnya',
            'Menampilkan :a - :b dari :n data', '(disaring dari :n data)', 'Data belum tersedia', 'Tidak ada data yang cocok', 'Belum ada Data Center.', ':r rak · :p perangkat',
            'Tambahkan Data Center dan Rak untuk melihat visualnya.', ':x belum punya rak.', 'Tambah Rak', 'Detail rak', 'Terpakai :a dari :b (:c%) · :n perangkat', 'Tambah di U:n',
            'Belum ditempatkan (:n):', 'Klik untuk menampilkan data Data Center ini', 'Lihat di Visual Rak'])->mapWithKeys(fn ($k) => [$k => __($k)])
            ->put('portal', __('Data ini berasal dari :portal. Ubah atau hapus di sana; perubahannya otomatis masuk ke sini.', ['portal' => App\Services\Sinkron::portal()])),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
