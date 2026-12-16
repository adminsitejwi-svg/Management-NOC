@extends('pemantauan.kerangka', ['pt' => $r['pt']])

@php
    use App\Services\Pemantauan\Perangkat;
    use App\Services\Pemantauan\Waktu;
    $waktu = fn (?string $w) => $w ? Waktu::format('d-m-Y H:i:s', Waktu::detik($w)) : '-';
    $warna = ['Up' => 'lencana-baik', 'Down' => 'lencana-bahaya', 'Unknown' => 'lencana-waspada'];
    $yaTidak = fn ($v) => $v ? __('Aktif') : __('Nonaktif');
    $kartu = [
        ['Informasi Device', 'server', [
            'Hostname' => $d['hostname'], 'IP Address' => $d['ip_address'], 'Vendor' => $d['vendor'], 'Model' => $d['model'], 'Device Group' => $d['device_group'],
            'Location' => $d['lokasi'], 'PT / Judul' => $r['tempat'], 'Description' => $d['deskripsi'],
        ]],
        ['Konfigurasi SNMP', 'gigi', [
            'SNMP Version' => Perangkat::SNMP_VERSION[$d['snmp_version']] ?? $d['snmp_version'], 'SNMP Port' => $d['snmp_port'], 'SNMP Community' => $adaCommunity ? '••••••••' : __('Belum diisi'),
            'Polling Interval' => $d['polling_interval'].' '.__('detik'), 'SNMP' => $yaTidak($d['snmp_enabled']), 'Monitoring' => $yaTidak($d['monitoring_enabled']),
        ]],
        ['Informasi Sistem (SNMP)', 'info', [
            'System Name' => $d['sys_name'], 'System Description' => $d['sys_descr'], 'System Location' => $d['sys_location'], 'System Contact' => $d['sys_contact'],
            'Jumlah Interface' => $d['if_number'], 'Terakhir Up' => $waktu($d['last_up']), 'Ditambahkan' => $waktu($d['created_at']),
        ]],
    ];
@endphp

@section('judul', $d['hostname'])

@section('pantau')
    <header class="pengguna-judul">
        <span class="ikon-bulat"><x-ikon nama="server" /></span>
        <div>
            <h1>{{ $d['hostname'] }}</h1>
            <p class="redup">{{ $d['ip_address'] }} &middot; {{ $r['tempat'] ?: __('Belum ditentukan PT-nya') }}</p>
        </div>
        <div class="pantau-tombol">
            <a class="tombol" href="{{ $kembali }}"><x-ikon nama="kiri" /> {{ __('Kembali') }}</a>
            @if ($r['bisaPoll'])
                <button type="button" class="tombol" data-poll="{{ $d['id'] }}" data-muat-ulang><x-ikon nama="segar" /> {{ __('Baca sekarang') }}</button>
            @endif
            <a class="tombol tombol-utama" href="{{ route('pemantauan.ubah', $d['id']) }}"><x-ikon nama="ubah" /> {{ __('Ubah') }}</a>
            <button type="button" class="tombol tombol-bahaya" data-hapus-device="{{ $d['id'] }}" data-nama="{{ $d['hostname'] }} ({{ $d['ip_address'] }})"><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
        </div>
    </header>

    <dl class="pantau-angka pantau-keadaan">
        <div><dt>Status</dt><dd><span class="lencana {{ $warna[$r['status']] ?? '' }}">{{ $r['status'] }}</span></dd></div>
        <div><dt>Response Time</dt><dd>{{ $r['ms'] === null ? '-' : $r['ms'].' ms' }}</dd></div>
        <div><dt>Uptime</dt><dd>{{ $r['uptime'] }}</dd></div>
        <div><dt>{{ __('Terakhir di-poll') }}</dt><dd>{{ $r['poll'] ?? __('Belum pernah di-poll') }}</dd></div>
    </dl>

    @if ($d['last_error'])
        <p class="pantau-galat" role="alert"><x-ikon nama="segitiga" /><span>{{ __($d['last_error']) }}</span></p>
    @endif

    <div class="pantau-kartu">
        @foreach ($kartu as [$judulKartu, $ikon, $isiKartu])
            <section class="pengguna-kartu">
                <h2><x-ikon :nama="$ikon" /> {{ __($judulKartu) }}</h2>
                <dl class="pantau-daftar">
                    @foreach ($isiKartu as $label => $nilai)
                        <div><dt>{{ __($label) }}</dt><dd>{{ $nilai ?: '-' }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>

    <section class="pengguna-kartu">
        <h2><x-ikon nama="riwayat" /> {{ __('Riwayat Status') }}</h2>
        <div class="pengguna-atur"><select class="pilih" id="riwayat-jumlah" aria-label="{{ __('Jumlah baris per halaman') }}">
            @foreach ([20, 50, 100] as $n)<option>{{ $n }}</option>@endforeach
        </select></div>
        <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Riwayat Status') }}">
            <table id="tabel-riwayat">
                <thead><tr><th scope="col">No</th><th scope="col">{{ __('Waktu') }}</th><th scope="col">Status</th><th scope="col">{{ __('Pesan') }}</th></tr></thead>
                <tbody>
                    @forelse ($riwayat as $l)
                        <tr><td>{{ $loop->iteration }}</td><td>{{ $waktu($l->created_at) }}</td><td><span class="lencana {{ $warna[$l->status] ?? '' }}">{{ $l->status }}</span></td><td>{{ preg_match('/^SNMP membalas \((\d+) ms\)$/', (string) $l->pesan, $m) ? __('SNMP membalas (:n ms)', ['n' => $m[1]]) : __((string) $l->pesan) }}</td></tr>
                    @empty
                        <tr><td class="kosong" colspan="4">{{ __('Belum ada perubahan status yang tercatat.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
