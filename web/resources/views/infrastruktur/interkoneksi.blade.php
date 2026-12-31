{{-- Data Center & Interkoneksi: daftar Data Center | tabel interkoneksi. Isinya digambar js/interkoneksi.js. --}}
@extends('infrastruktur.kerangka')

@section('judul', 'Data Center & Interkoneksi')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $ekspor = ['salin' => ['dokumen', __('Salin')], 'csv' => ['dokumen', 'Export CSV'], 'xlsx' => ['dokumen', 'Export Excel'], 'pdf' => ['dokumen', 'Export PDF']];

    // Isian: [nama, label, wajib, selebar pop up, atribut]
    $form = [
        'dc' => [
            ['nama_dc', 'Nama Data Center', true, false, ['maxlength' => 255]],
            ['lokasi_rak', 'Lokasi Rak', true, false, ['maxlength' => 255]],
            ['alamat_dc', 'Lokasi Data Center (Alamat)', true, true, []],
        ],
        'ik' => [
            ['kode_interkoneksi', 'Kode Interkoneksi', true, false, ['maxlength' => 100]],
            ['customer', 'Customer', true, false, ['maxlength' => 255]],
            ['data_center_id', 'Data Center', true, true, []],
            ['sumber', 'Sumber', true, false, []],
            ['tujuan', 'Tujuan', true, false, ['maxlength' => 255]],
            ['label_kabel', 'Label Kabel', false, false, ['maxlength' => 255]],
            ['status', 'Status', false, false, []],
            ['note', 'Note', false, true, []],
        ],
    ];
    $pilihan = [
        'data_center_id' => ['-- Pilih Data Center --', $dc->mapWithKeys(fn ($d) => [$d->id => "{$d->nama_dc} - {$d->lokasi_rak}"])->all()],
        'sumber' => ['-- Pilih Sumber --', array_combine($sumber, $sumber)],
        'status' => ['-- Pilih Status --', array_combine($status, $status)],
    ];
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/rak-dc.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/interkoneksi.css') }}">
    <script src="{{ $berkas('js/ekspor.js') }}" defer></script>
    <script src="{{ $berkas('js/interkoneksi.js') }}" defer></script>
@endpush

@section('infrastruktur')
    <div class="rak-dc ik">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="tukar" /></span>
            <h1>Data Center &amp; Interkoneksi</h1>
            <a class="rak-polos rak-kembali" href="{{ route('kartu-infrastruktur') }}"><x-ikon nama="panah-kiri" /> {{ __('Infrastructure') }}</a>
            <button type="button" class="rak-biru" data-tambah="ik"><x-ikon nama="tambah" /> {{ __('Tambah Interkoneksi') }}</button>
        </div>

        <div class="ik-susunan">
            <aside class="rak-panel ik-dc">
                <div class="ik-judul">
                    <x-ikon nama="gedung" />
                    <h2>Data Center</h2>
                    <button type="button" class="rak-biru" data-tambah="dc" title="{{ __('Tambah Data Center') }}" aria-label="{{ __('Tambah Data Center') }}"><x-ikon nama="tambah" /></button>
                </div>
                <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari-dc" autocomplete="off" placeholder="{{ __('Cari data center...') }}" aria-label="{{ __('Cari data center...') }}"></label>
                <div class="ik-daftar" id="daftar-dc"></div>
                <p class="ik-kosong" id="dc-kosong" hidden></p>
            </aside>

            <section class="rak-panel ik-data">
                <div class="rak-alat">
                    <div class="rak-tombol">
                        <select id="per" class="rak-pilih" aria-label="{{ __('Jumlah baris per halaman') }}">
                            @foreach ([10, 15, 25, 50] as $n)
                                <option>{{ $n }}</option>
                            @endforeach
                            <option value="0">{{ __('Semua') }}</option>
                        </select>
                        @foreach (['customer' => __('Semua Customer'), 'status' => __('Semua Status')] as $k => $teks)
                            <select id="saring-{{ $k }}" class="rak-pilih ik-saring" aria-label="{{ ucfirst($k) }}">
                                <option value="">{{ $teks }}</option>
                                @foreach ($interkoneksi->pluck($k)->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $v)
                                    <option>{{ $v }}</option>
                                @endforeach
                            </select>
                        @endforeach
                    </div>
                    <div class="rak-tombol">
                        <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari" autocomplete="off" placeholder="{{ __('Cari data...') }}" aria-label="{{ __('Cari data...') }}"></label>
                        <button type="button" class="rak-polos" id="reset"><x-ikon nama="segar" /> Reset</button>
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
                <div class="rak-gulir" id="gulir" tabindex="0" role="region" aria-label="Data Interkoneksi"><table><thead><tr></tr></thead><tbody></tbody></table></div>
                <div class="rak-kaki"><span id="info" role="status"></span><nav id="nomor-halaman" aria-label="{{ __('Halaman') }}"></nav></div>
            </section>
        </div>
    </div>

    @foreach ($form as $jenis => $kolom)
        <dialog class="rak-dialog {{ $jenis === 'dc' ? 'is-detail' : '' }}" id="dialog-{{ $jenis }}" aria-labelledby="judul-{{ $jenis }}">
            <div class="rak-dialog-kepala">
                <h2 id="judul-{{ $jenis }}"></h2>
                <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
            </div>
            <form method="post" @if ($jenis === 'ik') enctype="multipart/form-data" @endif>
                @csrf
                <input type="hidden" name="_method" value="post">
                <div class="rak-isian">
                    @if ($jenis === 'dc')
                        {{-- Tanpa name: hanya mengisi Nama & Alamat di bawahnya. --}}
                        <div class="penuh">
                            <label for="kelompok">{{ __('Kelompok Data Center') }}</label>
                            <select id="kelompok"><option value="">{{ __('-- Data Center baru --') }}</option></select>
                            <small>{{ __('Pilih Data Center yang sudah ada agar lokasi rak ini masuk ke kelompoknya. Nama & alamat terisi otomatis.') }}</small>
                        </div>
                    @endif
                    @foreach ($kolom as [$n, $label, $wajib, $penuh, $atribut])
                        <div @class(['penuh' => $penuh])>
                            <label for="{{ $jenis }}-{{ $n }}">{{ __($label) }} @if ($wajib)<b>*</b>@endif</label>
                            @php($umum = new Illuminate\View\ComponentAttributeBag(['id' => "{$jenis}-{$n}", 'name' => $n, 'required' => $wajib] + $atribut))
                            @if (isset($pilihan[$n]))
                                <select {{ $umum }}>
                                    <option value="">{{ __($pilihan[$n][0]) }}</option>
                                    @foreach ($pilihan[$n][1] as $nilai => $teks)
                                        <option value="{{ $nilai }}">{{ $teks }}</option>
                                    @endforeach
                                </select>
                            @elseif (in_array($n, ['alamat_dc', 'note'], true))
                                <textarea rows="3" maxlength="5000" {{ $umum }}></textarea>
                            @else
                                <input autocomplete="off" {{ $umum }}>
                            @endif
                        </div>
                    @endforeach
                    @if ($jenis === 'ik')
                        <div class="penuh">
                            <label for="ik-file">{{ __('Dokumen') }} <span>(PDF, PNG, JPG - {{ __('maks.') }} 10 MB)</span></label>
                            <input type="file" id="ik-file" name="file_dokumen" accept=".pdf,.png,.jpg,.jpeg">
                            <div class="ik-berkas" id="berkas-lama" hidden>
                                <span>{{ __('File saat ini:') }}</span>
                                <a target="_blank" rel="noopener"><x-ikon nama="klip" /> <span></span></a>
                                <label><input type="checkbox" name="hapus_dokumen" value="1"> {{ __('Hapus file') }}</label>
                                <small>{{ __('Pilih file baru untuk mengganti file saat ini.') }}</small>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="rak-dialog-aksi">
                    <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                    <button type="button" class="rak-abu" data-tutup>{{ __('Batal') }}</button>
                </div>
            </form>
        </dialog>
    @endforeach

    <dialog class="rak-dialog is-detail" id="dialog-lihat" aria-labelledby="judul-lihat">
        <div class="rak-dialog-kepala">
            <h2 id="judul-lihat">{{ __('View Data Interkoneksi') }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <dl class="rak-detail" id="isi-lihat"></dl>
        <div class="rak-dialog-aksi is-kanan"><button type="button" class="rak-abu" data-tutup>{{ __('Tutup') }}</button></div>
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

    @foreach (['mata', 'sunting', 'sampah', 'bawah', 'tambah', 'klip'] as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach

    <script type="application/json" id="data-ik">{!! json_encode([
        'alamat' => route('infrastruktur.interkoneksi'),
        'dc' => $dc, 'ik' => $interkoneksi, 'portal' => $portal, 'lama' => session('form_lama'),
        'kata' => collect(['Aksi', 'Hapus', 'Kode Interkoneksi', 'Customer', 'Nama Data Center', 'Lokasi Rak', 'Sumber', 'Tujuan', 'Label Kabel', 'Status', 'Note', 'Dokumen', 'Dibuat', 'Lihat',
            'Rak :x', ':n lokasi rak', 'Tambah lokasi rak ke Data Center ini', 'Edit Data Center', 'Hapus Data Center', 'Data center tidak ditemukan.', 'Belum ada data center. Klik + untuk menambah.',
            'Tambah :x', 'Data Interkoneksi', 'Hapus :x?', ':x akan dihapus dan tidak dapat dikembalikan.', 'Batal', 'Belum Bisa', 'Belum Bisa Dihapus', 'Tambahkan Data Center lebih dulu.',
            'Data Center masih dipakai :n data interkoneksi. Pindahkan atau hapus data interkoneksinya dulu.', 'Data Kosong', 'Tidak ada data yang bisa diexport.', 'Data disalin', ':n baris disalin.', 'Data gagal disalin.',
            'File Tidak Valid', 'File Dokumen harus PDF, PNG, atau JPG.', 'File Dokumen maksimal 10 MB.', 'Sebelumnya', 'Selanjutnya', 'Menampilkan :a - :b dari :n data', '(disaring dari :n data)',
            'Data Interkoneksi belum tersedia', 'Tidak ada data yang cocok'])->mapWithKeys(fn ($k) => [$k => __($k)])
            ->put('portal', __('Data ini berasal dari :portal. Ubah atau hapus di sana; perubahannya otomatis masuk ke sini.', ['portal' => App\Services\Sinkron::portal()])),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
