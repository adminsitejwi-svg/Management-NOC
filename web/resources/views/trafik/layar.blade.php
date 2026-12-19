{{-- Screen / Network Wallboard: grafik traffic banyak interface dari banyak device dalam satu layar (layar NOC). Mengikuti halaman Screen di portal dev.jwi.id.
     Halaman ini hanya memuat daftar device; interface diambil js/layar.js saat device-nya dipilih. --}}
@extends('trafik.kerangka', ['halaman' => 'trafik.layar', 'd' => $device])

@section('judul', 'Screen')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $pilihan = [
        'layout' => ['is-hijau', 'kisi', __('Layout (baris x kolom)'), ['1x1' => 'Layout 1 × 1', '2x2' => 'Layout 2 × 2', '2x3' => 'Layout 2 × 3', '3x3' => 'Layout 3 × 3', '4x4' => 'Layout 4 × 4'], '2x2'],
        'rentang' => ['is-kuning', 'jam', __('Rentang grafik'), ['5m' => __('5 Menit terakhir (per detik)'), '10m' => __('10 Menit terakhir (per detik)'), '1h' => __('1 Jam terakhir'), '6h' => __('6 Jam terakhir'), '24h' => __('24 Jam terakhir')], '1h'],
    ];
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/layar.css') }}">
    @if ($device)<script src="{{ $berkas('js/layar.js') }}" defer></script>@endif
@endpush

@section('trafik')
    <div class="rak-dc tr sw" id="layar">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="layar-grafik" /></span>
            <div>
                <h1>Network Wallboard</h1>
                <p>{{ __('Traffic live banyak interface dari banyak perangkat dalam satu layar') }}</p>
            </div>
            @if ($device)
                <div class="rak-tombol">
                    <span class="sw-status" id="diperbarui" role="status">{{ __('Menunggu data...') }}</span>
                    <button type="button" class="rak-biru" id="penuh"><x-ikon nama="layar-penuh" /> <span>Fullscreen</span></button>
                </div>
            @endif
        </div>

        @if (! $device)
            <div class="rak-panel">
                <p><b>{{ __('Belum ada interface.') }}</b></p>
                <p class="tr-redup">{{ __('Tambahkan perangkat di Device Monitoring dengan SNMP v2c aktif, lalu tunggu polling pertama.') }}</p>
            </div>
        @else
            <div class="rak-panel sw-atur">
                <div class="sw-baris">
                    @foreach (['device' => ['', 'ruter', __('Pilih Device')], 'interface' => ['is-ungu is-lebar', 'sambung', __('Pilih Interface')]] as $k => [$kelas, $ikon, $judul])
                        <div class="tr-pilih sw-cari {{ $kelas }}" id="pilih-{{ $k }}">
                            <x-ikon :nama="$ikon" />
                            <button type="button" aria-haspopup="listbox" aria-expanded="false" aria-label="{{ $judul }}" disabled></button>
                            <x-ikon nama="bawah" />
                            <div hidden>
                                <input type="text" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="isi-{{ $k }}" aria-label="{{ $judul }}" placeholder="{{ $k === 'device' ? __('Cari hostname / IP...') : __('Cari interface / alias...') }}">
                                <div role="listbox" id="isi-{{ $k }}" aria-label="{{ $judul }}"></div>
                                <p hidden></p>
                            </div>
                        </div>
                    @endforeach
                    @foreach ($pilihan as $k => [$kelas, $ikon, $judul, $isi, $awal])
                        <label class="tr-pilih sw-lebar {{ $kelas }}"><x-ikon :nama="$ikon" />
                            <select id="{{ $k }}" aria-label="{{ $judul }}" autocomplete="off">
                                @foreach ($isi as $nilai => $teks)<option value="{{ $nilai }}" @selected($nilai === $awal)>{{ $teks }}</option>@endforeach
                            </select><x-ikon nama="bawah" /></label>
                    @endforeach
                    <button type="button" class="rak-biru" id="tambah"><x-ikon nama="tambah" /> Add Graph</button>
                    <button type="button" class="rak-polos" id="simpan"><x-ikon nama="simpan" /> Save Layout</button>
                    <button type="button" class="rak-polos" id="reset"><x-ikon nama="segar" /> Reset</button>
                </div>
                <p class="tr-redup tr-catatan">{{ __('Pilih interface dari perangkat mana pun, maksimal :n grafik (mengikuti layout yang dipilih). Layout tersimpan di browser ini. Data diperbarui tiap 60 detik (rentang 5 & 10 Menit: tiap detik); tekan Esc untuk keluar dari fullscreen.', ['n' => $maks]) }}</p>
            </div>

            <div class="sw-grid" id="grid"></div>
        @endif
    </div>

    @if ($device)
        @foreach (['silang', 'layar-penuh', 'layar-kecil'] as $i)<template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach

        <script type="application/json" id="data-layar">{!! json_encode([
            'device' => $device,
            'alamat' => ['interface' => route('trafik.layar.interface'), 'data' => route('trafik.layar.data'), 'detik' => route('trafik.layar.detik')],
            'token' => csrf_token(),
            'kata' => collect(['Belum ada interface', 'Memuat interface...', 'Gagal dimuat, klik untuk mencoba lagi', 'Tidak ditemukan', ':n lainnya, ketik untuk mempersempit', 'Memuat data...', 'Belum ada data traffic pada rentang ini.',
                'Menunggu sampel per detik...', 'Data per detik belum bisa diambil, mencoba lagi...', 'Diperbarui: :t', 'Diperbarui: :t (tiap detik)', 'Gagal memperbarui data', 'Menunggu data...', 'Belum ada grafik. Pilih perangkat dan interface, lalu klik Add Graph.',
                'Pilih interface', 'Pilih device lalu interface terlebih dahulu.', 'Sudah ada', 'Interface ini sudah ditampilkan.', 'Layout penuh', 'Layout ini maksimal :n grafik.', 'Tersimpan', 'Layout Screen berhasil disimpan di browser ini.',
                'Gagal', 'Browser tidak mengizinkan penyimpanan layout.', 'Browser tidak dapat mengaktifkan fullscreen.', 'Keluar Fullscreen', 'Layout tersimpan belum bisa dimuat, mencoba lagi...', 'Hapus'])
                ->mapWithKeys(fn ($k) => [$k => __($k)]),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    @endif
@endsection
