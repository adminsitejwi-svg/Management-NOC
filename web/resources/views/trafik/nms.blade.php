{{-- NMS Management (Live Monitoring): ringkasan semua device, latency / packet loss / CPU / RAM device terpilih, traffic live satu interface,
     daftar interface, dan semua device. Isinya digambar js/nms.js. --}}
@extends('trafik.kerangka', ['halaman' => 'trafik.nms'])

@section('judul', 'NMS Management')

@php
    use App\Services\Pemantauan\Antarmuka;
    use App\Services\Pemantauan\Metrik;

    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $status = ['Up' => 'centang-bulat', 'Down' => 'silang-bulat', 'Disabled' => 'cabut', 'Not Present' => 'putus', 'Unknown' => 'tanya',
        'Monitoring Off' => 'mata-tutup', 'SNMP Off' => 'cabut', 'v3 Pending' => 'kunci'];
    $kartu = [
        'total' => ['biru', 'gawai', 'Total Device', 'Terdaftar di Device Monitoring'],
        'up' => ['hijau', 'centang-bulat', 'Up', 'SNMP membalas'],
        'down' => ['merah', 'silang-bulat', 'Down', 'Tidak membalas SNMP'],
        'lain' => ['ungu', 'tanya', 'Unknown / Off', 'Belum di-poll / monitoring mati'],
    ];
    // KPI device terpilih: [ikon, warna, judul, pakai meteran]
    $kpi = [
        'latency' => ['jam-kilat', '#0ea5e9', 'Ping Latency', false],
        'loss' => ['gelombang', '#ef4444', 'Packet Loss', false],
        'cpu' => ['prosesor', '#16a34a', 'CPU Usage', true],
        'mem' => ['database', '#8b5cf6', 'Memory Usage', true],
    ];
    $mini = [
        'rx' => ['panah-bawah', 'var(--gfx-rx)', 'RX / Download', 'Rate sampel terakhir'],
        'tx' => ['panah-atas', 'var(--gfx-tx)', 'TX / Upload', 'Rate sampel terakhir'],
        'util' => ['meteran', '#f59e0b', 'Utilisasi', 'Speed -'],
        'waktu' => ['jam', '#16a34a', 'Sampel Terakhir', 'Sesuai polling interval device'],
    ];
    $rentang = ['5m' => ['5 Menit', '5 menit terakhir, diperbarui tiap detik'], '10m' => ['10 Menit', '10 menit terakhir, diperbarui tiap detik'], '1h' => ['1 Jam', '1 jam terakhir, sesuai polling interval device']];
    $boleh = auth()->user()->bisaMembuka(['slug' => 'pemantauan-jaringan']);
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/nms.css') }}">
    @if ($d)<script src="{{ $berkas('js/nms.js') }}" defer></script>@endif
@endpush

@section('trafik')
    <div class="rak-dc tr nms" id="nms">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="bumi-jaringan" /></span>
            <div>
                <h1>Network Management System</h1>
                <p>{{ __('Pantauan terpusat perangkat jaringan: status, latency, packet loss, CPU, RAM & traffic interface secara live') }}</p>
            </div>
            <div class="rak-tombol">
                @if ($d)
                    <span class="nms-live"><i></i> LIVE <span id="jam"></span></span>
                    <button type="button" class="rak-abu" id="penuh"><x-ikon nama="layar-penuh" /> <span>Fullscreen</span></button>
                    <button type="button" class="rak-biru tr-hijau" id="poll"><x-ikon nama="segar" /> <span>{{ __('Poll Sekarang') }}</span></button>
                @endif
                @if ($boleh)<a class="rak-abu" href="{{ route('pemantauan') }}"><x-ikon nama="layar-grafik" /> Device Monitoring</a>@endif
            </div>
        </div>

        <div class="tr-kartu">
            @foreach ($kartu as $k => [$warna, $ikon, $judul, $teks])
                <div class="tr-stat is-{{ $warna }}">
                    <i><x-ikon :nama="$ikon" /></i>
                    <span><span>{{ $judul }}</span><b id="angka-{{ $k }}">0</b><small>{{ __($teks) }}</small></span>
                    <x-ikon nama="batang" />
                </div>
            @endforeach
        </div>

        @if (! $d)
            <div class="rak-panel">
                <p><b>{{ __('Belum ada device.') }}</b></p>
                <p class="tr-redup">{{ __('Tambahkan perangkat di Device Monitoring dengan SNMP v2c aktif. Latency, CPU, RAM & traffic-nya muncul di sini setelah di-polling.') }}</p>
            </div>
        @else
            <section class="rak-panel nms-device" aria-label="{{ __('Device terpilih') }}">
                <form method="get" action="{{ route('trafik.nms') }}">
                    <label class="tr-pilih is-biru"><x-ikon nama="ruter" />
                        <select name="device" aria-label="{{ __('Pilih Device') }}" onchange="this.form.submit()">
                            @foreach ($semua as $o)<option value="{{ $o['id'] }}" @selected($o['id'] === $d['id'])>{{ $o['hostname'] }} ({{ $o['ip_address'] }})</option>@endforeach
                        </select><x-ikon nama="bawah" /></label>
                </form>
                <div class="nms-nama"><h2><span id="dev-nama">{{ $d['hostname'] }}</span> <span id="dev-status"></span></h2><p class="tr-redup" id="dev-info"></p></div>
                <dl>
                    <div><dt>Uptime</dt><dd id="dev-uptime">-</dd></div>
                    <div><dt>{{ __('Poll terakhir') }}</dt><dd id="dev-poll">-</dd></div>
                    <div><dt>Interval</dt><dd id="dev-interval">-</dd></div>
                </dl>
            </section>

            <div class="tr-mini nms-kpi">
                @foreach ($kpi as $k => [$ikon, $warna, $judul, $meteran])
                    <div><span><x-ikon :nama="$ikon" style="color:{{ $warna }}" /> {{ $judul }}</span><b id="kpi-{{ $k }}">-</b>
                        @if ($meteran)<i class="nms-meter"><i id="meter-{{ $k }}"></i></i>@endif<small id="ket-{{ $k }}"></small></div>
                @endforeach
            </div>

            <section class="rak-panel" id="panel-grafik" aria-label="Live Traffic">
                <div class="tr-atas">
                    <h2 class="nms-judul"><x-ikon nama="grafik-area" /> Live Traffic <small id="if-nama"></small></h2>
                    <div class="rak-tombol">
                        <label class="tr-pilih is-ungu is-lebar"><x-ikon nama="sambung" />
                            <select id="pilih-interface" aria-label="{{ __('Pilih Interface') }}"></select><x-ikon nama="bawah" /></label>
                        <div class="tr-rentang" role="group" aria-label="{{ __('Rentang grafik') }}">
                            @foreach ($rentang as $kode => [$label, $judul])<button type="button" data-rentang="{{ $kode }}" title="{{ __($judul) }}" aria-pressed="false">{{ __($label) }}</button>@endforeach
                        </div>
                    </div>
                </div>
                <div class="tr-mini">
                    @foreach ($mini as $k => [$ikon, $warna, $judul, $teks])
                        <div><span><x-ikon :nama="$ikon" style="color:{{ $warna }}" /> {{ __($judul) }}</span><b id="kini-{{ $k }}">-</b><small id="sub-{{ $k }}">{{ __($teks) }}</small></div>
                    @endforeach
                </div>
                <div class="tr-grafik">
                    <canvas id="grafik-trafik" role="img" aria-label="{{ __('Grafik traffic') }}"></canvas>
                    <p id="grafik-kosong" hidden></p>
                    <p id="grafik-muat" hidden>{{ __('Memuat data...') }}</p>
                </div>
                <p class="tr-detik" id="info-detik" hidden><x-ikon nama="aktivitas" /> <span></span></p>
            </section>

            <section class="rak-panel" aria-label="Interface Monitoring">
                <div class="nms-atas">
                    <div><h2 class="nms-judul"><x-ikon nama="sambung" /> Interface Monitoring</h2><p class="tr-redup" id="if-jumlah"></p></div>
                    <button type="button" class="rak-polos" id="lipat-interface" aria-expanded="true" aria-controls="isi-interface"></button>
                </div>
                <div id="isi-interface">
                    <div class="rak-saring">
                        <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari-interface" autocomplete="off" placeholder="{{ __('Cari interface / comment...') }}" aria-label="{{ __('Cari interface / comment...') }}"></label>
                        <label class="tr-pilih is-hijau is-kecil"><x-ikon nama="aktivitas" />
                            <select id="saring-status" aria-label="{{ __('Saring menurut status') }}">
                                <option value="">{{ __('Semua Status') }}</option>
                                @foreach (['Up', 'Down', 'Disabled', 'Not Present', 'Unknown'] as $s)<option>{{ $s }}</option>@endforeach
                            </select><x-ikon nama="bawah" /></label>
                        <label class="tr-pilih is-kecil"><x-ikon nama="daftar-angka" />
                            <select id="per" aria-label="{{ __('Jumlah baris per halaman') }}">
                                @foreach ([10, 25, 50, 100] as $n)<option value="{{ $n }}" @selected($n === 25)>{{ __(':n / halaman', ['n' => $n]) }}</option>@endforeach
                            </select><x-ikon nama="bawah" /></label>
                        <button type="button" class="rak-polos" id="reset"><x-ikon nama="segar" /> Reset</button>
                    </div>
                    <div class="rak-gulir" tabindex="0" role="region" aria-label="{{ __('Daftar interface') }}"><table id="tabel-interface">
                        <thead><tr>@foreach (['No', 'Aksi', 'Interface', 'Speed', 'Admin', 'Status', 'RX / Download', 'TX / Upload', 'Utilisasi', 'Sampel Terakhir'] as $j)<th scope="col">{{ __($j) }}</th>@endforeach</tr></thead><tbody></tbody>
                    </table></div>
                    <div class="rak-kaki"><span id="info" role="status"></span><nav id="nomor-halaman" aria-label="{{ __('Halaman') }}"></nav></div>
                </div>
            </section>

            <section class="rak-panel" aria-label="All Monitored Devices">
                <div class="nms-atas">
                    <h2 class="nms-judul"><x-ikon nama="server" /> All Monitored Devices</h2>
                    <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari-device" autocomplete="off" placeholder="{{ __('Cari hostname, IP, vendor, lokasi...') }}" aria-label="{{ __('Cari hostname, IP, vendor, lokasi...') }}"></label>
                </div>
                <div class="rak-gulir" tabindex="0" role="region" aria-label="All Monitored Devices"><table id="tabel-device">
                    <thead><tr>@foreach (['No', 'Device', 'Group / Lokasi', 'Status', 'Latency', 'Packet Loss', 'CPU', 'RAM', 'Uptime', 'Poll Terakhir', 'Aksi'] as $j)<th scope="col">{{ __($j) }}</th>@endforeach</tr></thead><tbody></tbody>
                </table></div>
                <p class="tr-redup tr-catatan">{{ __('Selama halaman ini terbuka, device di-poll otomatis sesuai polling interval masing-masing.') }}
                    {{ Metrik::bisaPing() ? __('Latency & packet loss dari ping ICMP server.') : __('Server tidak bisa menjalankan ping, latency memakai waktu respon SNMP.') }}
                    {{ __('CPU & RAM lewat SNMP. Riwayat disimpan :n hari, traffic :t hari.', ['n' => Metrik::RETENSI_HARI, 't' => Antarmuka::RETENSI_HARI]) }} <span id="info-cek"></span></p>
            </section>
        @endif
    </div>

    @if ($d)
        @foreach (array_unique([...array_values($status), 'grafik-garis', 'riwayat', 'mata', 'layar-penuh', 'layar-kecil']) as $i)<template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach

        <script type="application/json" id="data-nms">{!! json_encode([
            'device' => $d['id'], 'perangkat' => $perangkat, 'versi' => $versi, 'baris' => $baris, 'pilih' => $pilih, 'ikon' => $status,
            'rentang' => array_map(fn ($r) => __($r[0]), $rentang),
            // 0 diganti nomor interface oleh skrip.
            'alamat' => ['data' => route('trafik.nms.data', $d['id']), 'detik' => route('trafik.nms.detik', $d['id']), 'poll' => route('trafik.poll', $d['id']), 'grafik' => route('trafik.grafik', 0),
                'device' => route('trafik.nms'), 'sensor' => $boleh ? route('pemantauan.sensor.detail', [$d['id'], 0]) : null],
            'token' => csrf_token(),
            'kata' => collect(['Belum ada interface', 'Gagal', 'Data grafik gagal dimuat.', 'Polling gagal, coba lagi.', 'Polling...', 'Poll Sekarang', 'Terakhir dicek :t.', 'Mengambil data per detik...', 'Diperbarui tiap detik',
                'Data per detik, diperbarui tiap 10 detik', 'Data per detik belum bisa diambil, mencoba lagi...', 'Waktu respon SNMP', 'per detik', 'rata-rata :r', 'SNMP tidak mengirim data CPU/RAM', ':n detik',
                'Sesuai polling interval device', 'Menunggu sampel traffic interface ini (:r terakhir).', ':n interface', ':n cocok dengan filter', 'Tampilkan di Live Traffic', 'History traffic 24 jam', 'Tidak ada interface yang cocok dengan filter.',
                'Belum ada data interface. Traffic mulai terhitung dari polling kedua.', 'Menampilkan :a - :b dari :n interface', 'Halaman :a / :b', 'Tidak ada device yang cocok.', 'Tampilkan Interface List', 'Sembunyikan Interface List', 'Keluar Fullscreen',
                'Browser tidak dapat mengaktifkan fullscreen.'])
                ->mapWithKeys(fn ($k) => [$k => __($k)]),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    @endif
@endsection
