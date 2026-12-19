{{-- Alert Center: kartu ringkasan, daftar alert dengan Acknowledge / Resolve, dan interface yang dikecualikan dari alert.
     Bagian bertanda data-segar diperbarui js/alert.js tiap menit. --}}
@extends('trafik.kerangka', ['halaman' => 'trafik.alert', 'd' => null])

@section('judul', 'Alert Center')

@php
    use App\Services\Pemantauan\Alert;

    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $tgl = fn (?string $w) => $w ? preg_replace('/^(\d+)-(\d+)-(\d+)/', '$3-$2-$1', $w) : '-';
    $kartu = [
        'open' => ['merah', 'lonceng', 'Open Alerts', 'Belum ditangani'],
        'acknowledged' => ['biru', 'orang', 'Acknowledged', 'Sedang ditangani'],
        'critical' => ['merah', 'seru', 'Critical Active', 'Masih aktif'],
        'warning' => ['kuning', 'segitiga', 'Warning Active', 'Masih aktif'],
        'resolved' => ['hijau', 'centang-bulat', 'Resolved', 'Sudah selesai'],
    ];
    // [warna, ikon]
    $lencana = [
        'critical' => ['merah', 'seru'], 'warning' => ['kuning', 'segitiga'], 'info' => ['biru', 'info'],
        'open' => ['merah', 'lonceng'], 'acknowledged' => ['biru', 'orang'], 'resolved' => ['hijau', 'centang-bulat'],
        'up' => ['hijau', 'centang-bulat'], 'down' => ['merah', 'silang-bulat'], 'unknown' => ['biru', 'tanya'],
    ];
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/alert.css') }}">
    <script src="{{ $berkas('js/alert.js') }}" defer></script>
@endpush

@section('trafik')
    <div class="rak-dc tr al" id="alert">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon nama="lonceng" /></span>
            <div>
                <h1>Alert Center</h1>
                <p>{{ __('Pantauan terpusat gangguan jaringan: perangkat offline, latency, packet loss, CPU, RAM & interface down') }}</p>
            </div>
            <div class="rak-tombol"><a class="rak-biru" href="{{ route('trafik.nms') }}"><x-ikon nama="bumi-jaringan" /> NMS</a></div>
        </div>

        <div class="tr-kartu al-kartu" data-segar="kartu">
            @foreach ($kartu as $k => [$warna, $ikon, $judul, $teks])
                <div class="tr-stat is-{{ $warna }}"><i><x-ikon :nama="$ikon" /></i>
                    <span><span>{{ $judul }}</span><b>{{ number_format($ringkas[$k], 0, ',', '.') }}</b><small>{{ __($teks) }}</small></span></div>
            @endforeach
        </div>

        <section class="rak-panel" aria-label="{{ __('Daftar alert') }}">
            <form method="get" action="{{ route('trafik.alert') }}" class="rak-saring">
                <label class="tr-pilih is-kecil is-biru"><x-ikon nama="aktivitas" />
                    <select name="status" data-kirim aria-label="{{ __('Saring menurut status') }}">
                        @foreach (Alert::STATUS as $k => $nama)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ __($nama) }}</option>@endforeach
                    </select><x-ikon nama="bawah" /></label>
                <label class="tr-pilih is-kecil is-kuning"><x-ikon nama="segitiga" />
                    <select name="severity" data-kirim aria-label="{{ __('Saring menurut severity') }}">
                        @foreach (Alert::SEVERITY as $k => $nama)<option value="{{ $k }}" @selected($f['severity'] === $k)>{{ __($nama) }}</option>@endforeach
                    </select><x-ikon nama="bawah" /></label>
                <label class="rak-cari"><x-ikon nama="cari" /><input type="search" name="q" value="{{ $f['q'] }}" maxlength="100" placeholder="{{ __('Cari hostname / IP...') }}" aria-label="{{ __('Cari hostname / IP...') }}"></label>
                <input type="date" name="dari" class="al-tanggal" value="{{ $f['dari'] }}" title="{{ __('Tanggal mulai') }}" aria-label="{{ __('Tanggal mulai') }}">
                <input type="date" name="sampai" class="al-tanggal" value="{{ $f['sampai'] }}" title="{{ __('Tanggal akhir') }}" aria-label="{{ __('Tanggal akhir') }}">
                <label class="tr-pilih is-kecil is-hijau"><x-ikon nama="daftar-angka" />
                    <select name="per" data-kirim aria-label="{{ __('Jumlah baris per halaman') }}">
                        @foreach ($pilihanPer as $n)<option value="{{ $n }}" @selected($alert->perPage() === $n)>{{ __(':n / halaman', ['n' => $n]) }}</option>@endforeach
                    </select><x-ikon nama="bawah" /></label>
                <input type="hidden" name="per_if" value="{{ $interface->perPage() }}">
                <button class="rak-biru"><x-ikon nama="saring" /> {{ __('Terapkan') }}</button>
                <a class="rak-polos" href="{{ route('trafik.alert') }}"><x-ikon nama="segar" /> Reset</a>
                <a class="rak-polos" href="{{ route('trafik.alert.ekspor', $f) }}" download><x-ikon nama="unduh" /> Export CSV</a>
            </form>

            <div data-segar="alert">
                <div class="rak-gulir" tabindex="0" role="region" aria-label="{{ __('Daftar alert') }}"><table class="al-tabel">
                    <thead><tr>@foreach (['No', 'Aksi', 'Severity', 'Alert / Device', 'Pesan', 'Status', 'Terakhir Terlihat'] as $j)<th scope="col">{{ __($j) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse ($alert as $a)
                            <tr>
                                <td>{{ $alert->firstItem() + $loop->index }}</td>
                                <td><div class="al-aksi">
                                    @if ($a->status === 'resolved')
                                        <span class="tr-redup">{{ __('Sudah selesai') }}</span>
                                    @else
                                        @if ($a->status === 'open')
                                            <form method="post" action="{{ route('trafik.alert.akui', $a->id) }}">@csrf<button class="is-biru"><x-ikon nama="orang" /> Acknowledge</button></form>
                                        @endif
                                        <form method="post" action="{{ route('trafik.alert.selesai', $a->id) }}" data-tanya="{{ $a->title }}">@csrf<button class="is-hijau"><x-ikon nama="centang" /> Resolve</button></form>
                                    @endif
                                </div></td>
                                <td><span class="rak-lencana {{ $lencana[$a->severity][0] }}"><x-ikon :nama="$lencana[$a->severity][1]" />{{ ucfirst($a->severity) }}</span></td>
                                <td class="al-lipat"><strong>{{ $a->title }}</strong><small>{{ implode(' · ', array_filter([$a->hostname ?? 'Unknown device', $a->ip_address, $a->if_name])) }}</small></td>
                                <td class="al-lipat">{{ Alert::pesan($a) }}</td>
                                <td class="al-lipat"><span class="rak-lencana {{ $lencana[$a->status][0] }}"><x-ikon :nama="$lencana[$a->status][1]" />{{ ucfirst($a->status) }}</span>
                                    @if ($a->acknowledged_by)<small>{{ __('oleh :nama, :waktu', ['nama' => $a->acknowledged_by, 'waktu' => $tgl($a->acknowledged_at)]) }}</small>@endif
                                    @if ($a->resolved_at)<small>{{ __('selesai :waktu', ['waktu' => $tgl($a->resolved_at)]) }}</small>@endif</td>
                                <td>{{ $tgl($a->last_seen) }}<small>{{ __('Pertama: :waktu', ['waktu' => $tgl($a->first_seen)]) }}</small></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="kosong">{{ __('Tidak ada alert untuk filter ini.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                @include('trafik._halaman', ['hal' => $alert, 'nama' => 'alert'])
            </div>
            <p class="tr-redup tr-catatan">{{ __('Alert muncul otomatis saat: device tidak membalas ping, latency ≥ :latency ms, packet loss ≥ :packet_loss%, CPU ≥ :cpu%, RAM ≥ :memory%, atau interface fisik down (admin up). Alert selesai sendiri kalau kondisinya pulih.', Alert::AMBANG) }}</p>
        </section>

        <section class="rak-panel" id="alert-interface" aria-labelledby="judul-interface">
            <div class="al-atas">
                <div><h2 id="judul-interface"><x-ikon nama="gigi" /> Interface Alert Settings</h2><p class="tr-redup">{{ __('Exclude hanya mematikan alert, monitoring interface tetap jalan') }}</p></div>
                <form method="get" action="{{ route('trafik.alert') }}#alert-interface">
                    @foreach ([...$f, 'per' => $alert->perPage(), 'hal' => $alert->currentPage()] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <label class="tr-pilih is-kecil is-hijau"><x-ikon nama="daftar-angka" />
                        <select name="per_if" data-kirim aria-label="{{ __('Jumlah baris per halaman') }}">
                            @foreach ($pilihanPer as $n)<option value="{{ $n }}" @selected($interface->perPage() === $n)>{{ __(':n / halaman', ['n' => $n]) }}</option>@endforeach
                        </select><x-ikon nama="bawah" /></label>
                </form>
            </div>
            <div data-segar="interface">
                <div class="rak-gulir" tabindex="0" role="region" aria-labelledby="judul-interface"><table class="al-tabel">
                    <thead><tr>@foreach (['No', 'Aksi', 'Device', 'Interface', 'Status Interface', 'Alert'] as $j)<th scope="col">{{ __($j) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse ($interface as $i)
                            @php
                                $aktif = $i->dikecualikan === null;
                                $s = [1 => 'up', 2 => 'down'][(int) $i->oper_status] ?? 'unknown';
                            @endphp
                            <tr>
                                <td>{{ $interface->firstItem() + $loop->index }}</td>
                                <td><div class="al-aksi"><form method="post" action="{{ route('trafik.alert.interface', $i->id) }}">@csrf<button class="{{ $aktif ? 'is-merah' : 'is-hijau' }}" name="aktif" value="{{ $aktif ? 0 : 1 }}"><x-ikon :nama="$aktif ? 'lonceng-mati' : 'lonceng'" /> {{ $aktif ? 'Exclude' : 'Enable' }}</button></form></div></td>
                                <td><strong>{{ $i->hostname }}</strong><small>{{ $i->ip_address }}</small></td>
                                <td>{{ $i->if_name }}@if ($i->if_alias)<small>{{ $i->if_alias }}</small>@endif</td>
                                <td><span class="rak-lencana {{ $lencana[$s][0] }}"><x-ikon :nama="$lencana[$s][1]" />{{ ucfirst($s) }}</span></td>
                                <td><span class="rak-lencana {{ $aktif ? 'hijau' : 'kuning' }}"><x-ikon :nama="$aktif ? 'lonceng' : 'lonceng-mati'" />{{ $aktif ? 'Alert Enabled' : 'Excluded' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="kosong">{{ __('Belum ada interface terdaftar.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                @include('trafik._halaman', ['hal' => $interface->fragment('alert-interface'), 'nama' => 'interface'])
            </div>
        </section>
    </div>

    <dialog class="rak-dialog is-tanya" id="dialog-tanya" aria-labelledby="judul-tanya">
        <span class="rak-seru" aria-hidden="true">?</span>
        <h2 id="judul-tanya">{{ __('Resolve alert ini?') }}</h2>
        <p></p>
        <form method="dialog" class="rak-dialog-aksi"><button class="rak-biru tr-hijau" value="ya">{{ __('Ya, Resolve') }}</button><button class="rak-abu" autofocus>{{ __('Batal') }}</button></form>
    </dialog>
@endsection
