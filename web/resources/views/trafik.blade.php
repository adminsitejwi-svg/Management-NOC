{{-- Analisis Trafik: kartu ringkasan, grafik RX/TX satu interface, dan tabel semua interface device itu. Isinya digambar js/trafik.js. --}}
@extends('trafik.kerangka', ['halaman' => 'trafik'])

@section('judul', 'Traffic Monitoring')

@php
    use App\Services\Pemantauan\Antarmuka;
    use App\Services\Pemantauan\Trafik;

    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $ekspor = ['salin' => __('Salin'), 'csv' => 'Export CSV', 'xlsx' => 'Export Excel', 'pdf' => 'Export PDF'];
    $status = ['Up' => 'centang-bulat', 'Down' => 'silang-bulat', 'Disabled' => 'cabut', 'Not Present' => 'putus', 'Unknown' => 'tanya'];
    // Kartu: [warna, ikon, judul, keterangan, saringan status]
    $kartu = [
        'total' => ['biru', 'sambung', 'Total Interface', 'Pada device terpilih', ''],
        'up' => ['hijau', 'centang-bulat', 'Interface Up', 'Link terhubung', 'Up'],
        'down' => ['merah', 'silang-bulat', 'Interface Down', 'Aktif tapi link putus', 'Down'],
    ];
    $boleh = auth()->user()->bisaMembuka(['slug' => 'pemantauan-jaringan']);
@endphp

@push('kepala')
    @if ($d)
        @foreach (['js/ekspor.js', 'js/trafik.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
    @endif
@endpush

@section('trafik')
    <div class="rak-dc tr">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="grafik-area" /></span>
            <div>
                <h1>Traffic Monitoring</h1>
                <p>{{ __('Bandwidth RX/TX tiap interface perangkat lewat SNMP, diperbarui otomatis sesuai polling interval device') }}</p>
            </div>
            <div class="rak-tombol">
                @if ($boleh)<a class="rak-abu" href="{{ route('pemantauan') }}"><x-ikon nama="layar-grafik" /> Device Monitoring</a>@endif
                @if ($d)<button type="button" class="rak-biru tr-hijau" id="poll"><x-ikon nama="segar" /> <span>{{ __('Poll Sekarang') }}</span></button>@endif
            </div>
        </div>

        @if (! $d)
            <div class="rak-panel">
                <p><b>{{ __('Belum ada device.') }}</b></p>
                <p class="tr-redup">{{ __('Tambahkan perangkat di Device Monitoring dengan SNMP v2c aktif. Traffic interface-nya muncul di sini setelah di-polling.') }}</p>
            </div>
        @else
            <div class="rak-panel tr-kosong" id="belum" @if ($baris) hidden @endif>
                <p><b>{{ __('Belum ada data interface.') }}</b></p>
                <p class="tr-redup">{{ __('Klik Poll Sekarang atau tunggu polling berikutnya. Traffic mulai terhitung dari polling kedua, karena dihitung dari selisih counter antar polling.') }}</p>
            </div>

            <div class="tr-kartu">
                @foreach ($kartu as $k => [$warna, $ikon, $judul, $teks, $saring])
                    <button type="button" class="tr-stat is-{{ $warna }}" data-status="{{ $saring }}" aria-pressed="{{ $saring === '' ? 'true' : 'false' }}">
                        <i><x-ikon :nama="$ikon" /></i>
                        <span><span>{{ $judul }}</span><b id="angka-{{ $k }}">0</b><small>{{ __($teks) }}</small></span>
                        <x-ikon nama="batang" />
                    </button>
                @endforeach
                <div class="tr-stat is-ungu">
                    <i><x-ikon nama="naik-turun" /></i>
                    <span><span>Total Traffic</span>
                        <b class="tr-dua"><span title="RX / Download"><x-ikon nama="panah-bawah" /><span id="angka-rx">-</span></span><span title="TX / Upload"><x-ikon nama="panah-atas" /><span id="angka-tx">-</span></span></b>
                        <small>{{ __('Jumlah RX / TX interface Up') }}</small></span>
                    <x-ikon nama="batang" />
                </div>
            </div>

            <section class="rak-panel" id="panel-grafik" aria-label="{{ __('Grafik traffic') }}">
                <div class="tr-atas">
                    <form method="get" action="{{ route('trafik') }}">
                        <label class="tr-pilih is-biru"><x-ikon nama="ruter" />
                            <select name="device" aria-label="{{ __('Pilih Device') }}" onchange="this.form.submit()">
                                @foreach ($semua as $o)<option value="{{ $o['id'] }}" @selected($o['id'] === $d['id'])>{{ $o['hostname'] }} ({{ $o['ip_address'] }})</option>@endforeach
                            </select><x-ikon nama="bawah" /></label>
                        <label class="tr-pilih is-ungu is-lebar"><x-ikon nama="sambung" />
                            <select id="pilih-interface" aria-label="{{ __('Pilih Interface') }}"></select><x-ikon nama="bawah" /></label>
                    </form>
                    <div class="tr-rentang" role="group" aria-label="{{ __('Rentang grafik') }}">
                        @foreach (Trafik::RENTANG as $kode => [$label])<button type="button" data-rentang="{{ $kode }}" aria-pressed="false">{{ __($label) }}</button>@endforeach
                    </div>
                </div>

                <div class="tr-judul">
                    <div><h2><x-ikon nama="sambung" /> <span id="if-nama">-</span></h2><p class="tr-redup" id="if-info"></p></div>
                    <span id="if-status"></span>
                </div>

                <div class="tr-mini">
                    <div><span><x-ikon nama="panah-bawah" style="color:var(--gfx-rx)" /> RX / Download</span><b id="kini-rx">-</b><small id="kini-waktu">-</small></div>
                    <div><span><x-ikon nama="panah-atas" style="color:var(--gfx-tx)" /> TX / Upload</span><b id="kini-tx">-</b><small>{{ __('Rate sampel terakhir') }}</small></div>
                    @foreach (['rata' => ['rata-rata', 'Rata-rata RX / TX', '#16a34a'], 'maks' => ['tren-naik', 'Puncak RX / TX', '#f59e0b']] as $k => [$ikon, $judul, $warna])
                        <div><span><x-ikon :nama="$ikon" style="color:{{ $warna }}" /> {{ __($judul) }}</span>
                            <b class="is-dua"><span><x-ikon nama="panah-bawah" /><span id="{{ $k }}-rx">-</span></span><span><x-ikon nama="panah-atas" /><span id="{{ $k }}-tx">-</span></span></b><small data-lama>-</small></div>
                    @endforeach
                </div>

                <div class="tr-grafik">
                    <canvas id="grafik-trafik" role="img" aria-label="{{ __('Grafik traffic') }}"></canvas>
                    <p id="grafik-kosong" hidden>{{ __('Belum ada riwayat traffic pada rentang ini.') }}</p>
                    <p id="grafik-muat" hidden>{{ __('Memuat data...') }}</p>
                </div>
                <p class="tr-detik" id="info-detik" hidden><x-ikon nama="aktivitas" /> <span></span></p>
            </section>

            <section class="rak-panel" id="panel-tabel" aria-label="{{ __('Daftar interface') }}">
                <div class="rak-alat">
                    <div class="rak-tombol">
                        <select id="per" class="rak-pilih" aria-label="{{ __('Jumlah baris per halaman') }}">
                            @foreach ([10, 15, 25, 50] as $n)<option>{{ $n }}</option>@endforeach
                            <option value="0">{{ __('Semua') }}</option>
                        </select>
                        <label class="tr-pilih is-hijau is-kecil"><x-ikon nama="aktivitas" />
                            <select id="saring-status" aria-label="{{ __('Saring menurut status') }}">
                                <option value="">{{ __('Semua Status') }}</option>
                                @foreach (array_keys($status) as $s)<option>{{ $s }}</option>@endforeach
                            </select><x-ikon nama="bawah" /></label>
                        <label class="tr-cek" title="{{ __('Sembunyikan interface yang belum ada traffic') }}"><input type="checkbox" id="ada-trafik"> {{ __('Hanya ada traffic') }}</label>
                    </div>
                    <div class="rak-tombol">
                        <label class="rak-cari"><x-ikon nama="cari" /><input type="text" id="cari" autocomplete="off" placeholder="{{ __('Cari device, IP, interface, comment...') }}" aria-label="{{ __('Cari device, IP, interface, comment...') }}"></label>
                        <button type="button" class="rak-polos" id="reset"><x-ikon nama="segar" /> Reset</button>
                        <details class="ekspor rak-ekspor">
                            <summary class="rak-polos"><x-ikon nama="unduh" /> <span>Export</span> <x-ikon nama="bawah" /></summary>
                            <div>@foreach ($ekspor as $cara => $teks)<button type="button" data-ekspor="{{ $cara }}"><x-ikon nama="dokumen" /> {{ $teks }}</button>@endforeach</div>
                        </details>
                    </div>
                </div>
                <div class="rak-gulir" id="gulir" tabindex="0" role="region" aria-label="{{ __('Daftar interface') }}"><table><thead><tr></tr></thead><tbody></tbody></table></div>
                <div class="rak-kaki"><span id="info" role="status"></span><nav id="nomor-halaman" aria-label="{{ __('Halaman') }}"></nav></div>
                <p class="tr-redup tr-catatan">{{ __('Device ini di-polling otomatis sesuai polling interval-nya.') }}
                    {{ __('Rate = selisih counter octets interface × 8 / selisih waktu polling; riwayat rinci disimpan :n hari.', ['n' => Antarmuka::RETENSI_HARI]) }} <span id="info-cek"></span></p>
            </section>
        @endif
    </div>

    @if ($d)
        @foreach ([...array_values($status), 'bawah', 'grafik-garis'] as $i)<template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>@endforeach

        <script type="application/json" id="data-trafik">{!! json_encode([
            'device' => ['id' => $d['id'], 'nama' => $d['hostname'], 'ip' => $d['ip_address']],
            'versi' => $versi, 'baris' => $baris, 'pilih' => $pilih, 'ikon' => $status,
            'rentang' => array_map(fn ($r) => __($r[0]), Trafik::RENTANG),
            // 0 diganti nomor interface oleh skrip.
            'alamat' => ['data' => route('trafik.data', $d['id']), 'poll' => route('trafik.poll', $d['id']), 'grafik' => route('trafik.grafik', 0), 'detik' => route('trafik.detik', 0)],
            'token' => csrf_token(),
            'kata' => collect(['Aksi', 'Utilisasi', 'Update Terakhir', 'Grafik', 'Tampilkan grafik', 'Belum ada interface', 'Sampel :t', 'Belum ada sampel', ':r terakhir (:n sampel)', 'Menampilkan :a - :b dari :n interface', '(disaring dari :n interface)',
                'Data interface belum tersedia', 'Tidak ada interface yang cocok dengan pencarian', 'Sebelumnya', 'Selanjutnya', 'Data Kosong', 'Tidak ada data yang bisa diexport.', 'Data disalin', ':n baris disalin.', 'Data gagal disalin.',
                'Gagal', 'Data grafik gagal dimuat.', 'Polling gagal, coba lagi.', 'Polling...', 'Poll Sekarang', 'Terakhir dicek :t.', 'Mengambil data per detik...', 'Diperbarui tiap detik', 'Data per detik, diperbarui tiap 10 detik', 'Data per detik belum bisa diambil, mencoba lagi...'])
                ->mapWithKeys(fn ($k) => [$k => __($k)]),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    @endif
@endsection
