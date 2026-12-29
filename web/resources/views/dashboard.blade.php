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
    $status = [
        'kritis' => ['Kritis', 'lencana-bahaya', 'segitiga'],
        'menunggu' => ['Menunggu', 'lencana-waspada', 'jam'],
        'proses' => ['Dikerjakan', 'lencana-biru', 'segar'],
        'selesai' => ['Selesai', 'lencana-baik', 'centang'],
    ];
    $menu = fn (string $slug) => match ($slug) {
        'pemantauan-jaringan' => route('pemantauan'),
        'downtime-all-customer-retail' => route('downtime-retail'),
        'downtime-all-customer-corporate' => route('downtime-corporate'),
        default => route('segera-hadir', $slug),
    };
    $totalTiket = array_sum($statusTiket);
    $totalPenyebab = array_sum(array_column($penyebab, 'jumlah'));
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
                    @foreach ([$ringkasan[0], ['ikon' => 'segitiga', 'nilai' => $insiden ?? '–', 'nama' => __('Insiden terbuka')], $ringkasan[1]] as $r)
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
                <script src="{{ asset('js/dasbor-dude.js').'?v='.filemtime(public_path('js/dasbor-dude.js')) }}" defer></script>
            @endpush
            <script type="application/json" id="data-dasbor-dude">{!! json_encode([
                'alamat' => route('dude.toko'),
                'satuan' => app()->getLocale() === 'en' ? ['d', 'h', 'min', 's'] : ['hari', 'jam', 'menit', 'detik'],
                'kata' => collect([':n toko', 'dari :n toko', 'Belum ada.', 'Data The Dude belum bisa diambil, mencoba lagi...', 'Data terakhir :t yang lalu, menunggu server The Dude...'])->mapWithKeys(fn ($t) => [$t => __($t)]),
            ], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endif

        <section class="kotak area-spanduk">
            <div class="spanduk" id="spanduk" aria-label="{{ __('Pintasan') }}" role="group">
                <div class="spanduk-atur">
                    <span class="spanduk-titik" aria-hidden="true"></span>
                    <button type="button" data-geser="-1" aria-label="{{ __('Pintasan sebelumnya') }}"><x-ikon nama="kiri" /></button>
                    <button type="button" data-geser="1" aria-label="{{ __('Pintasan berikutnya') }}"><x-ikon nama="kanan" /></button>
                </div>
                <div class="spanduk-isi">
                    @foreach ([
                        ['Pantau seluruh jaringan dari satu layar.', 'Uptime, trafik, dan gangguan pelanggan terkumpul di satu dashboard.', 'Network Monitoring', 'pemantauan-jaringan'],
                        ['Tangani gangguan sampai selesai.', 'Catat insiden, bagikan tugas, dan ikuti setiap tiket hingga ditutup.', 'Trouble Ticket', 'trouble-ticket'],
                        ['Laporan siap setiap hari.', 'Laporan harian, mingguan, dan bulanan tersusun di satu tempat.', 'Daily Report', 'daily-report'],
                    ] as [$judul, $teks, $tombol, $slug])
                        <article>
                            <h2>{{ __($judul) }}</h2>
                            <p>{{ __($teks) }}</p>
                            <a class="tombol tombol-utama" href="{{ $menu($slug) }}">{{ __($tombol) }}</a>
                        </article>
                    @endforeach
                </div>
                <svg class="spanduk-gambar" viewBox="0 0 200 200" fill="none" aria-hidden="true">
                    <g stroke="currentColor" stroke-width="2">
                        <circle cx="100" cy="100" r="92" opacity=".2"/><circle cx="100" cy="100" r="64" opacity=".3"/>
                        <path d="M100 62v40M100 102 42 138M100 102l58 36M100 102v46" stroke-dasharray="5 6" opacity=".7"/>
                    </g>
                    <g fill="currentColor"><rect x="70" y="26" width="60" height="38" rx="9"/><rect x="16" y="130" width="50" height="32" rx="8"/><rect x="75" y="146" width="50" height="32" rx="8"/><rect x="134" y="130" width="50" height="32" rx="8"/><circle cx="100" cy="102" r="13"/></g>
                    <g fill="#fff"><circle cx="83" cy="45" r="4"/><circle cx="96" cy="45" r="4"/><rect x="106" y="42" width="15" height="6" rx="3"/><circle cx="29" cy="146" r="3.5"/><circle cx="88" cy="162" r="3.5"/><circle cx="147" cy="146" r="3.5"/><rect x="38" y="143" width="18" height="6" rx="3"/><rect x="97" y="159" width="18" height="6" rx="3"/><rect x="156" y="143" width="18" height="6" rx="3"/></g>
                </svg>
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

        <section class="kotak area-tabel">
            <div class="kotak-kepala">
                <div><h2>{{ __('Gangguan pelanggan') }}</h2><p class="redup">{{ __('Rekap downtime pelanggan retail dan corporate') }}</p></div>
                <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="saring" placeholder="{{ __('Cari gangguan') }}" aria-label="{{ __('Cari gangguan di tabel') }}"></label>
            </div>
            <div class="tabel" id="tabel">
                <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel gangguan pelanggan') }}">
                    <table>
                        <thead>
                            <tr><th scope="col">{{ __('Pelanggan') }}</th><th scope="col">{{ __('Segmen') }}</th><th scope="col">{{ __('Wilayah') }}</th><th scope="col">{{ __('Penyebab') }}</th><th scope="col">{{ __('Durasi') }}</th><th scope="col" class="angka">{{ __('Terdampak') }}</th><th scope="col">{{ __('Status') }}</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($gangguan as [$nama, $segmen, $daerah, $sebab, $durasi, $terdampak, $st])
                                <tr data-cari="{{ Str::lower("{$nama} {$segmen} {$daerah} {$sebab} ".__($status[$st][0])) }}">
                                    <td><a class="sel-nama" href="{{ $menu($segmen === 'Retail' ? 'downtime-all-customer-retail' : 'downtime-all-customer-corporate') }}"><span class="kartu-ikon"><x-ikon :nama="$segmen === 'Retail' ? 'orang' : 'toko'" /></span><span>{{ $nama }}</span></a></td>
                                    <td><span class="lencana {{ $segmen === 'Retail' ? 'lencana-biru' : 'lencana-ungu' }}">{{ $segmen }}</span></td>
                                    <td>{{ $daerah }}</td>
                                    <td>{{ $sebab }}</td>
                                    <td>{{ $durasi }}</td>
                                    <td class="angka">{{ $terdampak }}</td>
                                    <td><span class="lencana lencana-lebar {{ $status[$st][1] }}">{{ __($status[$st][0]) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="kosong" id="saring-kosong" hidden>{{ __('Tidak ada gangguan yang cocok.') }}</p>
                </div>
                <div class="tabel-kaki">
                    <span id="tabel-info"></span>
                    <button type="button" class="tautan" data-semua hidden>{{ __('Tampilkan semua') }}</button>
                    <button type="button" class="tautan" data-halaman="-1"><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
                    <button type="button" class="tautan" data-halaman="1">{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
                </div>
            </div>
        </section>

        <section class="kotak area-sebaran">
            <h2>{{ __('Status tiket') }}</h2>
            <p class="redup">{{ __('Pembagian :n tiket bulan ini', ['n' => $totalTiket]) }}</p>
            <div class="pita">
                @foreach ($statusTiket as $st => $n)
                    <i class="isi-{{ $st }}" style="flex-grow: {{ $n }}" data-tip="{{ __($status[$st][0]) }}: {{ $n }} {{ __('tiket') }}"></i>
                @endforeach
            </div>
            <ul class="legenda">
                @foreach ($statusTiket as $st => $n)
                    <li><i class="isi-{{ $st }}"></i>{{ __($status[$st][0]) }} <strong>{{ $n }}</strong></li>
                @endforeach
            </ul>
        </section>

        <section class="kotak area-penyebab">
            <h2>{{ __('Penyebab gangguan') }}</h2>
            <p class="redup">{{ __('Gangguan dalam satu bulan') }}</p>
            <div class="donat">
                <svg viewBox="0 0 200 200" aria-hidden="true">
                    <circle cx="100" cy="100" r="92" class="donat-dasar"/>
                    @foreach ($penyebab as $p)
                        <circle cx="100" cy="100" r="92" pathLength="100" class="tingkat-{{ $loop->index }}" stroke-dasharray="{{ $p['panjang'] }} 100" stroke-dashoffset="{{ -$p['awal'] }}" data-tip="{{ $p['label'] }}: {{ $p['jumlah'] }} {{ __('gangguan') }}"/>
                    @endforeach
                </svg>
                <p><strong>{{ $totalPenyebab }}</strong><span class="redup">{{ __('total gangguan') }}</span></p>
            </div>
            <ul class="daftar-kelompok">
                @foreach ($penyebab as $p)
                    <li><i class="tingkat-{{ $loop->index }}"></i><span>{{ $p['label'] }}</span><strong>{{ number_format($p['persen'], 1, ',', '.') }}%</strong><span class="lencana">{{ $p['jumlah'] }} {{ __('kali') }}</span></li>
                @endforeach
            </ul>
        </section>

        <section class="kotak area-peta">
            <h2>{{ __('Peta gangguan') }}</h2>
            <p class="redup">{{ __('Jumlah gangguan per jam selama 7 hari, dan total gangguan per wilayah') }}</p>
            <div class="peta-isi">
                <div>
                    <div class="peta" role="img" aria-label="{{ __('Jumlah gangguan per hari dan jam') }}">
                        @foreach ($peta as $hari)
                            <span class="peta-hari">{{ $hari['hari'] }}</span>
                            @foreach ($hari['jam'] as $jam => $n)
                                <i @class(['tanpa-data' => $n === null, 'ada-gagal' => $n > 0]) style="--gagal: {{ min(100, 15 + $n * 17) }}%" data-tip="{{ $hari['hari'] }}, {{ sprintf('%02d:00', $jam) }}: {{ $n === null ? __('belum berjalan') : $n.' '.__('gangguan') }}"></i>
                            @endforeach
                        @endforeach
                        <span></span>
                        @foreach ([0, 6, 12, 18] as $jam)
                            <span class="peta-jam">{{ sprintf('%02d:00', $jam) }}</span>
                        @endforeach
                    </div>
                    <p class="peta-legenda redup"><i class="tanpa-data"></i>{{ __('Belum berjalan') }} <i></i>0 <i class="ada-gagal" style="--gagal: 32%"></i>1 <i class="ada-gagal" style="--gagal: 100%"></i>5 {{ __('gangguan') }}</p>
                </div>
                <div data-grafik="batang" data-nama="{{ __('Gangguan') }}" data-satuan="" data-isi="{{ json_encode($wilayah) }}"><div class="grafik grafik-batang"></div></div>
            </div>
        </section>
    </div>
@endsection
