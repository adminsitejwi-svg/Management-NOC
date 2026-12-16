{{-- NetMon ZTE: ONU & redaman tiap PON, dibaca lewat SSH ke OLT. Isinya digambar js/pemantauan-zte.js. --}}
@extends('pemantauan.kerangka', [
    'halaman' => 'zte',
    'isi' => ['zte' => $d ? [
        'akun' => $akun !== null, 'pon' => $pon, 'terakhir' => $akun['pon'] ?? null, 'olt' => $d['hostname'],
        'alamat' => collect(['akun', 'pon', 'onu', 'nama', 'detail', 'riwayat', 'live'])->mapWithKeys(fn ($k) => [$k => route('pemantauan.zte.'.$k, $d['id'])]),
        'rentang' => array_map(fn ($r) => $r[0], App\Services\Pemantauan\Olt::RENTANG),
    ] : null],
    'kata' => ['5 Menit', '1 Jam', '6 Jam', '24 Jam', '7 Hari', '30 Hari', 'Normal', 'Lemah', 'Sangat lemah', 'Terlalu kuat', 'Tidak terbaca', 'Kartu :k (:n PON)', ':n bermasalah', 'port down',
        'Mohon Ditunggu Sebentar', 'Membaca OLT...', 'Refresh dari OLT', 'Membaca semua ONU dari OLT untuk pertama kali. PON muncul di sini satu per satu, selesai dalam beberapa menit.',
        'Belum ada data tersimpan untuk PON :pon. Tekan "Refresh dari OLT" untuk membacanya langsung.', 'PON :pon belum ada ONU (port down).', 'Tidak ada ONU di PON :pon.',
        'Membaca nama pelanggan dari OLT: :a / :n', 'Tidak ada ONU yang cocok.', 'Semua Pelanggan (:n)', 'Tanpa nama (:n)', 'Menampilkan :a - :b dari :n ONU',
        'Nama / No. Pelanggan', 'Menguji login...', 'Membaca ONU :onu', 'Menghubungi OLT...', 'Terkoneksi ke ACS', 'Belum terkoneksi ke ACS', 'Informasi ONU', 'Tipe ONU', 'Status Admin', 'Jarak', 'Deskripsi',
        'Redaman', 'atenuasi :n dB', 'IP management tidak terbaca.', 'Riwayat Rx Power', 'Rentang grafik', 'Rx Terakhir', 'Rata-rata', 'Terendah (terburuk)', 'Tertinggi', 'Sampel :t', ':r terakhir (:n sampel)', 'Memuat data...', 'Belum ada riwayat Rx pada rentang ini.',
        '5 Menit = live dari OLT. Rentang lain dari sinkron otomatis tiap 5 menit. Garis putus: batas Lemah -25 dBm & Sangat lemah -28 dBm (tampil bila masuk skala).',
        'Mengambil Rx langsung dari OLT...', 'Live dari OLT · sampel tiap ±2 detik · :n sampel', 'Gagal membaca OLT (:pesan), mencoba lagi...', 'Berhenti: OLT tidak bisa dibaca 5 kali berturut-turut. Pilih 5 Menit lagi untuk mencoba.',
        'Sesi habis. Muat ulang halaman ini.', 'Jumlah baris per halaman'],
])

@php $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)); @endphp

@section('judul', 'NetMon ZTE')

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pemantauan-zte.css') }}">
    @if ($d)
        @foreach (['js/chart-4.4.1.js', 'js/nms-grafik.js', 'js/pemantauan-zte.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
    @endif
@endpush

@section('pantau')
    <header class="pengguna-judul">
        <span class="ikon-bulat"><x-ikon nama="server" /></span>
        <div>
            <h1>NetMon ZTE</h1>
            <p class="redup">{{ __('ONU & redaman OLT ZTE lewat SSH') }}@if ($d) · {{ $d['hostname'] }} ({{ $d['ip_address'] }})@endif</p>
        </div>
        <div class="pantau-tombol">
            @if (count($semua) > 1)
                <form method="get" action="{{ route('pemantauan.zte') }}"><select class="pilih" name="id" aria-label="{{ __('Pilih OLT') }}" onchange="this.form.submit()">
                    @foreach ($semua as $o)<option value="{{ $o['id'] }}" @selected($o['id'] === $d['id'])>{{ $o['hostname'] }} · {{ $o['ip_address'] }}</option>@endforeach
                </select></form>
            @endif
            @if ($d)<a class="tombol" href="{{ route('pemantauan.detail', $d['id']) }}"><x-ikon nama="layar" /> {{ __('Detail Device') }}</a>@endif
            <a class="tombol @if (! $d) tombol-utama @endif" href="{{ route('pemantauan.tambah', ['pt' => $pt, 'asal' => 'zte']) }}"><x-ikon nama="tambah" /> {{ __('Tambah OLT') }}</a>
        </div>
    </header>

    @if (! $d)
        <div class="pengguna-kartu"><div class="pantau-kosong"><p>{{ __('Belum ada OLT. Tambahkan OLT ZTE dulu, lalu isi akun SSH-nya di halaman ini.') }}</p></div></div>
    @else
        <section class="pengguna-kartu" id="zte">
            <div class="zte-atas">
                <h2><x-ikon nama="jaringan" /> {{ __('ONU & Redaman') }}</h2>
                @if ($akun)
                    <div class="zte-alat">
                        <select class="pilih" id="zte-pon" aria-label="{{ __('Pilih PON port (gpon_olt)') }}" disabled></select>
                        <button type="button" class="tombol tombol-utama" id="zte-segar"><x-ikon nama="segar" /> <span>{{ __('Refresh dari OLT') }}</span></button>
                        <select class="pilih" id="zte-otomatis" aria-label="{{ __('Muat ulang otomatis') }}">
                            <option value="0">{{ __('Auto refresh: mati') }}</option>
                            @foreach ([1, 2, 5, 10, 15] as $m)<option value="{{ $m }}" @selected($m === 5)>{{ __('Auto refresh: :n menit', ['n' => $m]) }}</option>@endforeach
                        </select>
                    </div>
                @endif
            </div>

            <div class="zte-akun">
                @if ($akun)
                    <span>SSH: <b>{{ $akun['user'] }}{{ '@' }}{{ $akun['host'] ?: $d['ip_address'] }}{{ $akun['port'] === 22 ? '' : ':'.$akun['port'] }}</b></span>
                    <button type="button" class="tombol" id="zte-ubah-akun"><x-ikon nama="ubah" /> {{ __('Ubah akun') }}</button>
                @else
                    <span>{{ __('Akun SSH OLT belum diatur. Isi dulu supaya data ONU bisa dibaca.') }}</span>
                    <button type="button" class="tombol tombol-utama" id="zte-ubah-akun"><x-ikon nama="kunci" /> {{ __('Isi Akun SSH') }}</button>
                @endif
            </div>

            <p class="zte-status" id="zte-status" role="status"></p>

            @if ($akun)
                <details class="zte-mentah" id="zte-mentah" hidden>
                    <summary>{{ __('Output mentah dari OLT') }}</summary>
                    <pre></pre>
                </details>

                <div id="zte-isi" hidden>
                    <div class="zte-kepala">
                        <h3 id="zte-judul"></h3>
                        <span class="redup" id="zte-sumber"></span>
                    </div>
                    <div class="zte-angka" id="zte-angka" role="group" aria-label="{{ __('Saring menurut status') }}"></div>

                    <div class="pengguna-atur pantau-atur">
                        <select class="pilih" id="jumlah" aria-label="{{ __('Jumlah baris per halaman') }}">
                            @foreach ([20, 50, 100] as $n)<option>{{ $n }}</option>@endforeach
                        </select>
                        <select class="pilih" id="zte-mutu" aria-label="{{ __('Saring menurut status') }}">
                            <option value="">{{ __('Semua Status') }}</option>
                            @foreach (['normal' => 'Normal', 'lemah' => 'Lemah', 'sangat' => 'Sangat lemah', 'kuat' => 'Terlalu kuat', 'na' => 'Tidak terbaca'] as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach
                        </select>
                        <select class="pilih" id="zte-nama" aria-label="{{ __('Saring menurut pelanggan') }}"></select>
                        <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="cari" placeholder="{{ __('Cari ONU / nama...') }}" aria-label="{{ __('Cari ONU') }}" autocomplete="off"></label>
                        <button type="button" class="tombol" id="zte-reset"><x-ikon nama="silang" /> Reset</button>
                        @include('pemantauan._ekspor')
                    </div>

                    <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel ONU') }}">
                        <table id="tabel-onu">
                            <thead><tr>
                                <th scope="col">No</th>
                                @foreach (['id' => 'ONU', 'nama' => 'Nama / No. Pelanggan', 'rx' => 'Rx Power (dBm)', 'mutu' => 'Status'] as $k => $label)
                                    <th scope="col"><button type="button" data-urut="{{ $k }}">{{ __($label) }} <x-ikon nama="bawah" /></button></th>
                                @endforeach
                                <th scope="col">{{ __('Aksi') }}</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="tabel-kaki">
                        <span id="info-tabel" role="status"></span>
                        <button type="button" class="tautan" data-halaman="-1"><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
                        <button type="button" class="tautan" data-halaman="1">{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
                    </div>
                </div>

                <p class="zte-keterangan">{{ __('Status redaman (Rx power ONU):') }}
                    @foreach ([['baik', 'Normal', '-8 s/d -25 dBm'], ['waspada', 'Lemah', '-25 s/d -28 dBm'], ['bahaya', 'Sangat lemah', '< -28 dBm'], ['bahaya', 'Terlalu kuat', '> -8 dBm'], ['', 'Tidak terbaca', 'N/A']] as [$warna, $label, $batas])
                        <span><span class="lencana @if ($warna) lencana-{{ $warna }} @endif">{{ __($label) }}</span> {{ app()->getLocale() === 'en' ? str_replace('s/d', 'to', $batas) : $batas }}</span>
                    @endforeach
                </p>
            @endif
        </section>

        <dialog class="dialog dialog-akses dialog-sempit" id="dialog-akun" aria-labelledby="judul-akun">
            <form method="post" action="{{ route('pemantauan.zte.akun', $d['id']) }}" data-tanpa-memuat autocomplete="off">
                @csrf
                <header><h2 id="judul-akun">{{ __('Akun SSH OLT') }}</h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
                <div class="dialog-isi">
                    <label><span>Username SSH</span><input name="ssh_user" value="{{ $akun['user'] ?? '' }}" maxlength="100" required autocomplete="off" spellcheck="false"></label>
                    <label><span>Password SSH</span><input type="password" name="ssh_password" maxlength="100" autocomplete="new-password" @required(! $akun)>
                        @if ($akun)<small class="redup">{{ __('Kosongkan bila username, host, dan port tidak diubah.') }}</small>@endif</label>
                    <label><span>Host</span><input name="ssh_host" value="{{ $akun['host'] ?? '' }}" maxlength="100" spellcheck="false">
                        <small class="redup">{{ __('Kosong = memakai IP device (:ip).', ['ip' => $d['ip_address']]) }}</small></label>
                    <label><span>Port</span><input type="number" name="ssh_port" value="{{ $akun['port'] ?? 22 }}" min="1" max="65535" required></label>
                    <p class="keterangan"><x-ikon nama="info" /> <span>{{ __('Login dicoba dulu sebelum disimpan. Password disimpan terenkripsi, dan OLT hanya dibaca, tidak diubah.') }}</span></p>
                    <p class="galat" role="alert" hidden></p>
                </div>
                <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama" data-simpan>{{ __('Simpan') }}</button></div>
            </form>
        </dialog>

        {{-- Detail satu ONU: susunan & tampilannya sama dengan popup Detail di dev.jwi.id/NetmonZte. --}}
        <dialog id="dialog-onu" aria-labelledby="judul-onu"><div class="onu-popup" id="isi-onu"></div></dialog>
        @foreach (['awan-ada', 'awan-mati', 'grafik-garis', 'antena', 'rata-rata', 'tren-turun', 'tren-naik', 'aktivitas', 'info'] as $i)
            <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
        @endforeach
    @endif
@endsection
