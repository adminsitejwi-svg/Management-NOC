{{-- Kartu angka, saringan, dan tabel (js/sla.js) untuk daftar laporan.
     $kartu = [[tautan, sedang dibuka, warna, ikon, judul, angka, keterangan]], $kolom = judul kolom, $saring = nomor kolom yang punya saringan.
     $jenisKolom (boleh tidak ada) = [nomor kolom => jenis di js/sla.js], mis. 'area' untuk teks panjang. --}}
@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $jenisKolom ??= [];
@endphp

@push('kepala')
    @foreach (['ekspor', 'sla'] as $f)<script src="{{ $berkas("js/{$f}.js") }}" defer></script>@endforeach
@endpush

<div class="insiden-kartu">
    @foreach ($kartu as [$tautan, $buka, $warna, $ikonKartu, $teks, $angka, $catatan])
        <a href="{{ $tautan }}" class="{{ $warna }}" @if ($buka) aria-current="true" @endif>
            <span><x-ikon :nama="$ikonKartu" /></span>
            <div><small>{{ $teks }}</small><b>{{ $angka }}</b><small>{{ $catatan }}</small></div>
        </a>
    @endforeach
</div>

<section class="rak-panel" aria-label="{{ $judulTabel }}">
    <div class="rak-alat">
        <div class="rak-tombol">
            <select id="per" class="rak-pilih" aria-label="{{ __('Jumlah baris per halaman') }}">
                @foreach ([10, 15, 25, 50] as $n)
                    <option>{{ $n }}</option>
                @endforeach
                <option value="0">{{ __('Semua') }}</option>
            </select>
            @foreach ($saring as $ke)
                <select class="rak-pilih sla-saring" data-saring="{{ $ke }}" aria-label="{{ $kolom[$ke] }}">
                    <option value="">{{ __('Semua :x', ['x' => $kolom[$ke]]) }}</option>
                    @foreach ($baris->map(fn ($b) => $b['isi'][$ke]['t'])->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $teks)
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
                    @foreach (['salin' => __('Salin'), 'csv' => 'Export CSV', 'xlsx' => 'Export Excel', 'pdf' => 'Export PDF'] as $cara => $teks)
                        <button type="button" data-ekspor="{{ $cara }}"><x-ikon nama="dokumen" /> {{ $teks }}</button>
                    @endforeach
                </div>
            </details>
        </div>
    </div>
    <div class="rak-gulir" id="gulir" tabindex="0" role="region" aria-label="{{ $judulTabel }}"><table><thead><tr></tr></thead><tbody></tbody></table></div>
    <div class="rak-kaki"><span id="info" role="status"></span><nav id="nomor-halaman" aria-label="{{ __('Halaman') }}"></nav></div>
</section>

@foreach (['mata', 'sunting', 'sampah', 'bawah'] as $i)
    <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
@endforeach

<script type="application/json" id="data-sla">{!! json_encode([
    'alamat' => $alamat,
    'judul' => $judulTabel,
    'aksi' => $aksi,
    'kolom' => array_map(fn ($k, $n) => ['judul' => $k, 'jenis' => $jenisKolom[$n] ?? (in_array($n, $lebar, true) ? 'relasi' : 'teks')], $kolom, array_keys($kolom)),
    'baris' => $baris,
    'kata' => collect(['No', 'Aksi', 'Lihat', 'Edit', 'Hapus', 'Dibuat', 'Diperbarui', 'Hapus :x?', ':x akan dihapus dan tidak dapat dikembalikan.', 'Batal', 'Belum Bisa', 'Data Kosong', 'Tidak ada data yang bisa diexport.',
        'Data disalin', ':n baris disalin.', 'Data gagal disalin.', 'Sebelumnya', 'Selanjutnya', 'Menampilkan :a - :b dari :n data', '(disaring dari :n data)', 'Tidak ada data yang cocok'])
        ->mapWithKeys(fn ($k) => [$k => __($k)])->put('kosong', __('Data :x belum tersedia', ['x' => $judulTabel])),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
