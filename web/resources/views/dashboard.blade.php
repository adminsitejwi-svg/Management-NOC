@extends('layout')

@section('judul', __('Dashboard'))

@php
    $wib = now('Asia/Jakarta');
    $salam = match (true) {
        $wib->hour < 4, $wib->hour >= 18 => 'malam',
        $wib->hour < 11 => 'pagi',
        $wib->hour < 15 => 'siang',
        default => 'sore',
    };
    // Status pengiriman barang: status => warna pitanya, dan pilihan bulannya (bulan ini + semua bulan yang punya pengiriman)
    $warnaTiket = ['Diterima' => 'selesai', 'Proses' => 'proses', 'Pending' => 'menunggu'];
    $totalTiket = $tiket === null ? null : collect($tiket)->flatten()->sum();
    $bulanTiket = collect(array_keys($tiket ?? []))->push($wib->format('Y-m'))->unique()->sortDesc()
        ->mapWithKeys(fn ($b) => [$b => \Carbon\CarbonImmutable::parse("{$b}-01")->translatedFormat('F Y')]);
    // Pilihan bulan: bulan ini + semua bulan yang punya gangguan, terbaru dulu ('2026-12' => 'Desember 2026')
    $bulanGangguan = $gangguan?->toBase()->map(fn ($g) => substr($g->start_time, 0, 7))->push($wib->format('Y-m'))->unique()->sortDesc()
        ->mapWithKeys(fn ($b) => [$b => \Carbon\CarbonImmutable::parse("{$b}-01")->translatedFormat('F Y')]);
    // rute => [nama, alamat data per detiknya]; 0 diganti nomor interface / device oleh skrip
    $sumber = [
        'trafik' => ['Traffic Monitoring', route('trafik.detik', 0)],
        'trafik.nms' => ['NMS Management', route('trafik.nms.detik', 0)],
    ];
@endphp

@if ($device)
    @push('kepala')
        @foreach (['chart-4.4.1', 'nms-grafik', 'trafik-umum', 'trafik-detik', 'dasbor-trafik'] as $f)<script src="{{ asset("js/{$f}.js").'?v='.filemtime(public_path("js/{$f}.js")) }}" defer></script>@endforeach
    @endpush
@endif

@if ($gangguan)
    @push('kepala')
        <script src="{{ asset('js/dasbor-gangguan.js').'?v='.filemtime(public_path('js/dasbor-gangguan.js')) }}" defer></script>
    @endpush
@endif

@if ($tiket !== null)
    @push('kepala')
        <script src="{{ asset('js/dasbor-tiket.js').'?v='.filemtime(public_path('js/dasbor-tiket.js')) }}" defer></script>
    @endpush
@endif

@section('isi')
    <div class="dasbor">
        <section class="kotak area-sapa">
            <div class="sapa-kepala">
                <p>{{ $wib->translatedFormat('l, j F Y') }}</p>
                <h1>{{ __('Selamat '.$salam) }}, {{ auth()->user()->name }}!</h1>
            </div>
            <div class="sapa-isi">
                <p class="redup">{{ __('Ringkasan hari ini.') }}</p>
                <ul class="angka-utama">
                    @foreach ([$ringkasan[0], ['ikon' => 'segitiga', 'nilai' => $insiden ?? '–', 'nama' => __('Insiden terbuka')], ['ikon' => 'truk', 'nilai' => $totalTiket === null ? '–' : \Illuminate\Support\Number::format($totalTiket, locale: app()->getLocale()), 'nama' => __('Total pengiriman barang')]] as $r)
                        <li><span class="ikon-bulat"><x-ikon :nama="$r['ikon']" /></span><strong>{{ $r['nilai'] }}</strong> <span>{{ $r['nama'] }}</span></li>
                    @endforeach
                </ul>
                {{-- Kronologi terbaru dari Manajemen Insiden, hanya sebagai info --}}
                <div class="sapa-aktivitas">
                    <h2>{{ __('Aktivitas insiden') }}</h2>
                    @if ($aktivitas?->isNotEmpty())
                        <select class="pilih" id="jenis-aktivitas" aria-label="{{ __('Status insiden') }}">
                            <option value="">{{ __('Semua') }}</option>
                            @foreach (\App\Models\LaporanInsiden::STATUS as $s)<option>{{ $s }}</option>@endforeach
                        </select>
                    @endif
                </div>
                @if ($aktivitas === null)
                    <p class="kosong">{{ __('Akun Anda belum diberi akses ke Manajemen Insiden.') }}</p>
                @else
                    <p class="kosong" id="aktivitas-kosong" @if ($aktivitas->isNotEmpty()) hidden @endif>{{ __('Belum ada aktivitas.') }}</p>
                    @if ($aktivitas->isNotEmpty())
                        <div class="aktivitas" tabindex="0" role="region" aria-label="{{ __('Aktivitas insiden') }}">
                            <ol>
                                @foreach ($aktivitas as $a)
                                    @php([$ikon, $warna] = ['Resolved' => ['centang', 'baik'], 'Pending' => ['segitiga', 'bahaya'], 'Monitoring' => ['jam', '']][$a->laporan->status] ?? ['segar', ''])
                                    <li data-jenis="{{ $a->laporan->status }}">
                                        <span @class(['ikon-bulat', "ikon-{$warna}" => $warna]) title="{{ $a->laporan->status }}"><x-ikon :nama="$ikon" /></span>
                                        <div><strong>{{ $a->laporan->pelanggan }}</strong><p title="{{ $a->informasi }}">{{ $a->informasi }}</p></div>
                                        <time datetime="{{ $a->wib()->toIso8601String() }}">{{ $a->laporan->status }} · {{ $a->wib()->translatedFormat('j M Y, H:i') }}</time>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                @endif
            </div>
        </section>

        {{-- Persen toko dari The Dude; $dude null = tanpa akses, false = belum diatur di .env --}}
        @foreach ([['uptime', 'up', 'Toko up', 'Baru up'], ['trafik', 'down', 'Toko down', 'Baru down']] as [$area, $k, $judul, $baru])
            <section class="kotak area-{{ $area }} dd dd-{{ $k }}" aria-labelledby="dd-{{ $k }}-judul">
                <h2 id="dd-{{ $k }}-judul">{{ __($judul) }}</h2>
                <p class="redup">@if ($dude)<a href="{{ route('dude') }}">Monitoring The Dude</a>@else Monitoring The Dude @endif</p>
                @if ($dude)
                    <div class="nilai-grafik">
                        <div>
                            <strong class="nilai" id="dd-{{ $k }}">–</strong>
                            <p><span class="lencana {{ $k === 'up' ? 'lencana-baik' : 'lencana-bahaya' }}" id="dd-{{ $k }}-banyak">{{ __('Memuat data...') }}</span> <span id="dd-{{ $k }}-dari"></span></p>
                        </div>
                        <ul class="dd-peta" id="dd-{{ $k }}-peta"></ul>
                    </div>
                    <h3>{{ __($baru) }}</h3>
                    <ul class="dd-baru" id="dd-{{ $k }}-baru"></ul>
                    <p class="dt-status dd-status" role="status" hidden></p>
                @else
                    <p class="kosong">{{ $dude === null ? __('Akun Anda belum diberi akses ke The Dude.') : __('Server The Dude belum diatur.') }}</p>
                @endif
            </section>
        @endforeach
        @if ($dude)
            @push('kepala')
                <link rel="stylesheet" href="{{ asset('css/dude-map.css').'?v='.filemtime(public_path('css/dude-map.css')) }}">
                @foreach (['dasbor-dude', 'dude-peta', 'dude-data', 'dasbor-peta'] as $f)<script src="{{ asset("js/{$f}.js").'?v='.filemtime(public_path("js/{$f}.js")) }}" defer></script>@endforeach
            @endpush
            <script type="application/json" id="data-dasbor-dude">{!! json_encode([
                'alamat' => route('dude.toko'),
                'petaToko' => array_map('trim', config('dude.peta_toko')),
                'satuan' => app()->getLocale() === 'en' ? ['d', 'h', 'min', 's'] : ['hari', 'jam', 'menit', 'detik'],
                'kata' => collect([':n toko', 'dari :n toko', 'Belum ada.', 'Data The Dude belum bisa diambil, mencoba lagi...', 'Data terakhir :t yang lalu, menunggu server The Dude...'])->mapWithKeys(fn ($t) => [$t => __($t)]),
            ], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endif

        {{-- Peta The Dude: muncul setelah tombolnya ditekan, tombol kiri/kanan untuk pindah map (js/dasbor-peta.js) --}}
        <section class="kotak area-spanduk">
            <div class="spanduk" id="pd">
                @if ($dude)
                    <button type="button" class="tombol tombol-utama" id="pd-buka">{{ __('Mau Lihat Map The dude?') }}</button>
                    <div class="pd" id="pd-isi" hidden>
                        <div class="pd-atur">
                            <button type="button" id="pd-kiri" title="{{ __('Map sebelumnya') }}" aria-label="{{ __('Map sebelumnya') }}" disabled><x-ikon nama="kiri" /></button>
                            <div aria-live="polite">
                                <a id="pd-nama" title="{{ __('Buka halaman') }}" href="{{ route('dude') }}">The Dude</a>
                                <small id="pd-ket"></small>
                            </div>
                            <button type="button" id="pd-kanan" title="{{ __('Map berikutnya') }}" aria-label="{{ __('Map berikutnya') }}" disabled><x-ikon nama="kanan" /></button>
                            <button type="button" class="pd-tutup" id="pd-tutup" title="{{ __('Tutup map') }}" aria-label="{{ __('Tutup map') }}">×</button>
                        </div>
                        <div class="dm-bingkai">
                            <div class="dm-gambar" id="pd-gambar"></div>
                            <p class="pd-tunggu" id="pd-tunggu" role="status">{{ __('Memuat data dari server The Dude...') }}</p>
                        </div>
                        <div class="pd-bawah">
                            <p class="pd-kabar" id="pd-kabar"></p>
                            <button type="button" id="pd-besar" title="{{ __('Perbesar') }}" aria-label="{{ __('Perbesar') }}">+</button>
                            <button type="button" id="pd-kecil" title="{{ __('Perkecil') }}" aria-label="{{ __('Perkecil') }}">−</button>
                            <button type="button" id="pd-pas" title="{{ __('Tampilkan seluruh map') }}" aria-label="{{ __('Tampilkan seluruh map') }}">⛶</button>
                        </div>
                    </div>
                    @include('dude-data')
                @else
                    <p class="kosong">{{ $dude === null ? __('Akun Anda belum diberi akses ke The Dude.') : __('Server The Dude belum diatur.') }}</p>
                @endif
            </div>
        </section>

        <section class="kotak area-grafik" aria-labelledby="dt-judul">
            <div class="kotak-kepala">
                <h2 id="dt-judul">{{ __('Analisis Trafik') }}</h2>
                @if ($device)
                    <a class="tombol tombol-utama" id="dt-buka" href="{{ route('trafik') }}">{{ __('Buka halaman') }} <x-ikon nama="kanan" /></a>
                @endif
            </div>
            @if ($device)
                <div class="dt-atas">
                    <select class="pilih" id="dt-sumber" aria-label="{{ __('Sumber data') }}">
                        @foreach ($sumber as $rute => [$nama, $detik])<option value="{{ $rute }}" data-detik="{{ $detik }}" data-alamat="{{ route($rute) }}">{{ $nama }}</option>@endforeach
                    </select>
                    <div class="dt-pilih">
                        <select class="pilih" id="dt-device" aria-label="Device Monitoring" title="Device Monitoring">
                            @foreach ($device as $d)<option value="{{ $d['id'] }}">{{ $d['hostname'] }} ({{ $d['ip_address'] }})</option>@endforeach
                        </select>
                        <select class="pilih" id="dt-vlan" aria-label="VLAN" title="VLAN" disabled></select>
                    </div>
                </div>
                <div class="dt-grafik">
                    <canvas id="dt-grafik" role="img" aria-label="{{ __('Grafik traffic') }}"></canvas>
                    <p id="dt-pesan" role="status">{{ __('Memuat data...') }}</p>
                </div>
                <p class="dt-status" id="dt-status" role="status" hidden></p>
                <script type="application/json" id="data-dasbor-trafik">{!! json_encode([
                    // 0 diganti nomor device oleh skrip.
                    'alamat' => ['data' => route('trafik.data', 0)],
                    'token' => csrf_token(),
                    'kata' => collect(['Memuat data...', 'Data grafik gagal dimuat.', 'Belum ada data interface.', 'Belum ada interface', 'Belum ada riwayat traffic pada rentang ini.', 'Interface lain', 'Mengambil data per detik...', 'Data per detik belum bisa diambil, mencoba lagi...'])->mapWithKeys(fn ($k) => [$k => __($k)]),
                ], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            @else
                <p class="kosong">{{ __($device === null ? 'Akun Anda belum diberi akses ke Analisis Trafik.' : 'Belum ada device.') }}</p>
            @endif
        </section>

        {{-- Data dari Downtime All Customer (Retail dan Corporate). Susunan dan fiturnya mengikuti kartu RFO di dev.jwi.id/dashboard-manager
             (permintaan user); disaring dan digambar oleh js/dasbor-gangguan.js. $gangguan null = tanpa akses ke keduanya. --}}
        <section class="kotak area-tabel" id="dg" aria-labelledby="dg-judul">
            <div class="kotak-kepala">
                <div><h2 id="dg-judul">{{ __('Gangguan pelanggan') }}</h2><p class="redup">{{ __('Rekap downtime pelanggan retail dan corporate') }}</p></div>
                @if ($gangguan)
                    <div class="dg-alat">
                        <select class="pilih" data-dg="segmen" aria-label="{{ __('Pilih segmen') }}" title="{{ __('Pilih segmen') }}">
                            <option value="">{{ __('Semua segmen') }}</option>
                            @foreach (['retail', 'corporate'] as $s)
                                @if (auth()->user()->bisaMembuka(['slug' => "downtime-{$s}"]))<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endif
                            @endforeach
                        </select>
                        <select class="pilih" data-dg="bulan" aria-label="{{ __('Pilih bulan dan tahun') }}" title="{{ __('Pilih bulan dan tahun') }}">
                            <option value="">{{ __('Semua data') }}</option>
                            @foreach ($bulanGangguan as $k => $nama)<option value="{{ $k }}">{{ $nama }}</option>@endforeach
                        </select>
                        <select class="pilih dg-batas" data-dg="batas" aria-label="{{ __('Jumlah data per halaman') }}" title="{{ __('Jumlah data per halaman') }}">
                            @foreach ([5, 10, 25, 50, 100] as $n)<option @selected($n === 10)>{{ $n }}</option>@endforeach
                        </select>
                        <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" data-dg="cari" autocomplete="off" placeholder="{{ __('Cari gangguan') }}" aria-label="{{ __('Cari gangguan di tabel') }}"></label>
                    </div>
                @endif
            </div>
            @if ($gangguan)
                <div class="tabel">
                    <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel gangguan pelanggan') }}">
                        <table>
                            <thead>
                                <tr><th scope="col">{{ __('Pelanggan') }}</th><th scope="col">{{ __('Segmen') }}</th><th scope="col">{{ __('Penyebab') }}</th><th scope="col">{{ __('Jenis Layanan') }}</th><th scope="col" class="dg-waktu">{{ __('Waktu Gangguan') }}</th><th scope="col">{{ __('Durasi') }}</th><th scope="col">Solver</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($gangguan as $g)
                                    @php($bulan = substr($g->start_time, 0, 7))
                                    <tr data-segmen="{{ $g->segmen }}" data-bulan="{{ $bulan }}" data-sebab="{{ Str::squish($g->problem) }}" @if ($loop->index >= 10) hidden @endif>
                                        <td><a class="sel-nama" title="{{ $g->client }}" href="{{ route("downtime-{$g->segmen}", ['bulan' => $bulan]) }}"><span class="kartu-ikon"><x-ikon :nama="$g->segmen === 'retail' ? 'orang' : 'toko'" /></span><span>{{ $g->client }}</span></a></td>
                                        <td><span class="lencana {{ $g->segmen === 'retail' ? 'lencana-biru' : 'lencana-ungu' }}">{{ ucfirst($g->segmen) }}</span></td>
                                        <td><span class="dg-klip" title="{{ $g->problem }}">{{ $g->problem }}</span></td>
                                        <td><span class="dg-klip" title="{{ $g->jenis_layanan }}">{{ $g->jenis_layanan }}</span></td>
                                        <td class="dg-waktu">{{ \Carbon\CarbonImmutable::parse($g->start_time)->format('d/m/Y H:i') }}</td>
                                        <td>{{ $g->durasi() }}</td>
                                        <td><span class="dg-klip" title="{{ $g->solver }}">{{ $g->solver }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="kosong" data-dg="kosong" @if ($gangguan->isNotEmpty()) hidden @endif>{{ __($gangguan->isEmpty() ? 'Belum ada gangguan.' : 'Tidak ada gangguan yang cocok.') }}</p>
                    </div>
                    <div class="tabel-kaki">
                        <span data-dg="info" role="status"></span>
                        <button type="button" class="tautan" data-dg="semua" hidden>{{ __('Tampilkan semua') }}</button>
                        <button type="button" class="tautan dg-sebelum" data-dg="sebelum" disabled><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
                        <button type="button" class="tautan" data-dg="berikut" disabled>{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
                    </div>
                </div>
                <script type="application/json" id="data-dasbor-gangguan">{!! json_encode([
                    'kata' => collect(['Menampilkan :a-:b dari :n gangguan', ':a-:b dari :n penyebab', ':n kali', 'Tampilkan semua', 'Tampilkan per halaman'])->mapWithKeys(fn ($k) => [$k => __($k)]),
                ], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            @else
                <p class="kosong">{{ __('Akun Anda belum diberi akses ke Downtime All Customer.') }}</p>
            @endif
        </section>

        {{-- Data dari Pengiriman Perangkat. Susunan dan fiturnya sama dengan "Status Maintenance Report" di dev.jwi.id/dashboard-manager
             (permintaan user); digambar oleh js/dasbor-tiket.js. $tiket null = tanpa akses ke halamannya. --}}
        <section class="kotak area-sebaran" id="st" aria-labelledby="st-judul">
            <div class="kotak-kepala">
                <h2 id="st-judul">{{ __('Status pengiriman barang') }}</h2>
                @if ($tiket !== null)
                    <select class="pilih" id="st-bulan" aria-label="{{ __('Pilih bulan dan tahun') }}" title="{{ __('Pilih bulan dan tahun') }}">
                        <option value="">{{ __('Semua data') }}</option>
                        @foreach ($bulanTiket as $k => $nama)<option value="{{ $k }}">{{ $nama }}</option>@endforeach
                    </select>
                @endif
            </div>
            @if ($tiket !== null)
                <div class="pita" id="st-pita" aria-hidden="true"></div>
                <ul class="legenda" id="st-ket" aria-live="polite">
                    @foreach ($warnaTiket as $s => $warna)
                        <li data-status="{{ $s }}" data-warna="isi-{{ $warna }}"><i class="isi-{{ $warna }}"></i><span>{{ __($s) }}</span> <strong>{{ collect($tiket)->sum($s) }}</strong></li>
                    @endforeach
                </ul>
                <script type="application/json" id="data-dasbor-tiket">{!! json_encode(['bulan' => (object) $tiket, 'satuan' => __('pengiriman')], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            @else
                <p class="kosong">{{ __('Akun Anda belum diberi akses ke Pengiriman Perangkat.') }}</p>
            @endif
        </section>

        {{-- Dihitung dari Problem pada gangguan di segmen dan bulan yang dipilih di tabel (js/dasbor-gangguan.js) --}}
        <section class="kotak area-penyebab" id="dg-sebab" aria-labelledby="dg-sebab-judul">
            <h2 id="dg-sebab-judul">{{ __('Penyebab gangguan') }}</h2>
            @if ($gangguan)
                <p class="redup" data-dg="ket">{{ __('Semua data') }}</p>
                <div class="donat">
                    <svg viewBox="0 0 200 200" aria-hidden="true"></svg>
                    <p><strong data-dg="total">{{ $gangguan->count() }}</strong><span class="redup">{{ __('total gangguan') }}</span></p>
                </div>
                <ul class="daftar-kelompok"></ul>
                <p class="kosong" data-dg="kosong" @if ($gangguan->isNotEmpty()) hidden @endif>{{ __('Belum ada gangguan.') }}</p>
                <div class="tabel-kaki dg-kaki">
                    <span data-dg="info" role="status"></span>
                    <button type="button" class="tautan dg-sebelum" data-dg="sebelum" aria-label="{{ __('Penyebab sebelumnya') }}" disabled><x-ikon nama="kiri" /> <span>{{ __('Sebelumnya') }}</span></button>
                    <button type="button" class="tautan" data-dg="berikut" aria-label="{{ __('Penyebab berikutnya') }}" disabled><span>{{ __('Berikutnya') }}</span> <x-ikon nama="kanan" /></button>
                </div>
            @else
                <p class="kosong">{{ __('Akun Anda belum diberi akses ke Downtime All Customer.') }}</p>
            @endif
        </section>

        {{-- Data dari Pengiriman Perangkat; jamnya = waktu data dicatat, karena Tanggal Kirim tidak punya jam --}}
        <section class="kotak area-peta">
            <h2>{{ __('Peta pengiriman barang') }}</h2>
            @if ($peta === null)
                <p class="kosong">{{ __('Akun Anda belum diberi akses ke Pengiriman Perangkat.') }}</p>
            @else
                <p class="redup">{{ __('Jumlah pengiriman yang dicatat per jam selama 7 hari, dan total pengiriman per tujuan') }}</p>
                <div class="peta-isi">
                    <div>
                        <div class="peta" role="img" aria-label="{{ __('Jumlah pengiriman per hari dan jam') }}">
                            @foreach ($peta as $hari)
                                <span class="peta-hari">{{ $hari['hari'] }}</span>
                                @foreach ($hari['jam'] as $jam => $n)
                                    <i @class(['tanpa-data' => $n === null, 'ada-isi' => $n > 0]) style="--kadar: {{ min(100, 15 + $n * 17) }}%" data-tip="{{ $hari['hari'] }}, {{ sprintf('%02d:00', $jam) }}: {{ $n === null ? __('belum berjalan') : $n.' '.__('pengiriman') }}"></i>
                                @endforeach
                            @endforeach
                            <span></span>
                            @foreach ([0, 6, 12, 18] as $jam)
                                <span class="peta-jam">{{ sprintf('%02d:00', $jam) }}</span>
                            @endforeach
                        </div>
                        <p class="peta-legenda redup"><i class="tanpa-data"></i>{{ __('Belum berjalan') }} <i></i>0 <i class="ada-isi" style="--kadar: 32%"></i>1 <i class="ada-isi" style="--kadar: 100%"></i>5+ {{ __('pengiriman') }}</p>
                    </div>
                    <div data-grafik="batang" data-nama="{{ __('Pengiriman') }}" data-satuan="" data-isi="{{ json_encode(['label' => array_map(strval(...), array_keys($perTujuan)), 'kini' => array_values($perTujuan)]) }}"><div class="grafik grafik-batang"></div></div>
                </div>
            @endif
        </section>
    </div>
@endsection
