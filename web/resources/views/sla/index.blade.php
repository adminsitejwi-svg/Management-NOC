{{-- Daftar data satu halaman (HalamanDataController). Saringan, tabel, dan ekspornya dikerjakan js/sla.js. --}}
@extends('sla.kerangka')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $judul = __($h['judul']);
    $urutan = array_keys($h['kolom']);
    $saring = array_filter($h['kolom'], fn ($k) => $k['saring'] ?? false);
    $ekspor = ['salin' => __('Salin'), 'csv' => 'Export CSV', 'xlsx' => 'Export Excel', 'pdf' => 'Export PDF'];
    $bulan = $baris->whereNotNull('bulan')->sortByDesc('bulan')->pluck('namaBulan', 'bulan');
@endphp

@section('judul', $judul)

@push('kepala')
    <script src="{{ $berkas('js/ekspor.js') }}" defer></script>
    <script src="{{ $berkas('js/sla.js') }}" defer></script>
@endpush

@section('sla')
    <div class="rak-dc sla">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon :nama="$h['ikon']" /></span>
            <div>
                <h1>{{ $judul }}</h1>
                <p>{{ __($h['keterangan']) }}</p>
            </div>
            <a class="rak-biru" href="{{ route($rute.'.tambah', $halaman) }}"><x-ikon nama="tambah" /> {{ __('Tambah') }}</a>
        </div>

        <section class="rak-panel" aria-label="{{ $judul }}">
            <div class="rak-alat">
                <div class="rak-tombol">
                    <select id="per" class="rak-pilih" aria-label="{{ __('Jumlah baris per halaman') }}">
                        @foreach ([10, 15, 25, 50] as $n)
                            <option>{{ $n }}</option>
                        @endforeach
                        <option value="0">{{ __('Semua') }}</option>
                    </select>
                    @isset($h['bulan'])
                        <select class="rak-pilih sla-saring" data-saring="bulan" aria-label="{{ __('Bulan') }}">
                            <option value="">{{ __('Semua Bulan') }}</option>
                            @foreach ($bulan as $nilai => $teks)
                                <option value="{{ $nilai }}">{{ $teks }}</option>
                            @endforeach
                        </select>
                    @endisset
                    @foreach ($saring as $nama => $k)
                        @php($ke = array_search($nama, $urutan, true))
                        <select class="rak-pilih sla-saring" data-saring="{{ $ke }}" aria-label="{{ __($k['label']) }}">
                            <option value="">{{ __('Semua :x', ['x' => __($k['label'])]) }}</option>
                            @foreach ($baris->map(fn ($b) => $b['isi'][$ke]['t'])->reject(fn ($t) => $t === '-')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $teks)
                                <option>{{ $teks }}</option>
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
                            @foreach ($ekspor as $cara => $teks)
                                <button type="button" data-ekspor="{{ $cara }}"><x-ikon nama="dokumen" /> {{ $teks }}</button>
                            @endforeach
                        </div>
                    </details>
                </div>
            </div>
            <div class="rak-gulir" id="gulir" tabindex="0" role="region" aria-label="{{ $judul }}"><table><thead><tr></tr></thead><tbody></tbody></table></div>
            <div class="rak-kaki"><span id="info" role="status"></span><nav id="nomor-halaman" aria-label="{{ __('Halaman') }}"></nav></div>
        </section>
    </div>

    <dialog class="rak-dialog is-detail" id="dialog-lihat" aria-labelledby="judul-lihat">
        <div class="rak-dialog-kepala">
            <h2 id="judul-lihat">{{ __('Lihat :x', ['x' => $judul]) }}</h2>
            <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
        </div>
        <dl class="rak-detail" id="isi-lihat"></dl>
        <div class="rak-dialog-aksi is-kanan"><button type="button" class="rak-abu" data-tutup>{{ __('Tutup') }}</button></div>
    </dialog>

    {{-- Tanpa hapus = pemberitahuan saja. --}}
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

    @foreach (['mata', 'sunting', 'sampah', 'bawah', 'klip'] as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach

    <script type="application/json" id="data-sla">{!! json_encode([
        'alamat' => route($rute.'.halaman', $halaman),
        'judul' => $judul,
        'kolom' => array_map(fn ($k) => ['judul' => __($k['label']), 'jenis' => $k['jenis']], array_values($h['kolom'])),
        'baris' => $baris,
        'kata' => collect(['No', 'Aksi', 'Lihat', 'Edit', 'Hapus', 'Dibuat', 'Diperbarui', 'Hapus :x?', ':x akan dihapus dan tidak dapat dikembalikan.', 'Batal', 'Belum Bisa', 'Data Kosong', 'Tidak ada data yang bisa diexport.',
            'Data disalin', ':n baris disalin.', 'Data gagal disalin.', 'Sebelumnya', 'Selanjutnya', 'Menampilkan :a - :b dari :n data', '(disaring dari :n data)', 'Tidak ada data yang cocok'])
            ->mapWithKeys(fn ($k) => [$k => __($k)])->put('kosong', __('Data :x belum tersedia', ['x' => $judul])),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
