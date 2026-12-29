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
@endphp

@section('isi')
    <p class="pesan">{{ __('Angka di halaman ini masih contoh. Data asli akan tampil setelah modulnya selesai dibuat.') }}</p>

    <div class="dasbor">
        <section class="kotak area-sapa">
            <div class="sapa-kepala">
                <p>{{ $wib->translatedFormat('l, j F Y') }}</p>
                <h1>{{ __('Selamat '.$salam) }}, {{ auth()->user()->name }}!</h1>
            </div>
            <div class="sapa-isi">
                <p class="redup">{{ __('Ringkasan hari ini.') }}</p>
                <ul class="angka-utama">
                    @foreach ($ringkasan as $r)
                        <li><span class="ikon-bulat"><x-ikon :nama="$r['ikon']" /></span><strong>{{ $r['nilai'] }}</strong> <span>{{ $r['nama'] }}</span></li>
                    @endforeach
                </ul>
                <p class="redup">{{ __('Tiket terbaru.') }}</p>
                <ul class="kartu-daftar">
                    @foreach ($tiket as $t)
                        <li><a href="{{ $menu('trouble-ticket') }}">
                            <span class="kartu-ikon"><x-ikon nama="tiket" /></span>
                            <span class="kartu-teks"><strong>{{ $t['judul'] }}</strong><small>{{ $t['info'] }}</small></span>
                            <span class="lencana lencana-ikon {{ $status[$t['status']][1] }}" title="{{ __($status[$t['status']][0]) }}"><x-ikon :nama="$status[$t['status']][2]" /><span class="tersembunyi">{{ __($status[$t['status']][0]) }}</span></span>
                        </a></li>
                    @endforeach
                </ul>
                <a class="tautan tautan-kanan" href="{{ $menu('trouble-ticket') }}">{{ __('Semua tiket') }} <x-ikon nama="kanan" /></a>
            </div>
        </section>

        @foreach ([['uptime', 'Uptime jaringan', 'Rata-rata 24 jam terakhir', $uptime, 'mini-garis', '%'], ['trafik', 'Trafik puncak', 'Tertinggi dalam 24 jam', $trafik, 'mini-batang', ' Gbps']] as [$area, $judul, $info, $d, $jenis, $satuan])
            <section class="kotak area-{{ $area }}" data-grafik="{{ $jenis }}" data-nama="{{ __($judul) }}" data-satuan="{{ $satuan }}" data-isi="{{ json_encode($d['deret']) }}">
                <h2>{{ __($judul) }}</h2>
                <p class="redup">{{ __($info) }}</p>
                <div class="nilai-grafik">
                    <div>
                        <strong class="nilai">{{ $d['nilai'] }}</strong>
                        <p><span class="lencana {{ $d['baik'] ? 'lencana-baik' : 'lencana-waspada' }}">{{ $d['beda'] }}</span> {{ __('dari kemarin') }}</p>
                    </div>
                    <div class="grafik"></div>
                </div>
            </section>
        @endforeach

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

        <section class="kotak area-grafik">
            <div class="kotak-kepala">
                <div><h2>{{ __('Trafik jaringan') }}</h2><p class="redup">{{ __('Total trafik dibanding periode sebelumnya, dalam Gbps') }}</p></div>
                <ul class="legenda"><li><i class="warna-lalu"></i>{{ __('Periode sebelumnya') }}</li><li><i class="warna-kini"></i>{{ __('Periode ini') }}</li></ul>
            </div>
            <select class="pilih" id="periode" aria-label="{{ __('Periode grafik trafik') }}">
                <option value="24">{{ __('24 jam terakhir') }}</option>
                <option value="72">{{ __('3 hari terakhir') }}</option>
            </select>
            <div id="grafik-trafik" data-grafik="garis" data-pilih="periode" data-nama="{{ __('Trafik') }}" data-satuan=" Gbps" data-isi="{{ json_encode($grafik) }}"><div class="grafik grafik-besar"></div></div>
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

        <section class="kotak area-aktivitas">
            <div class="kotak-kepala">
                <div><h2>{{ __('Aktivitas terbaru') }}</h2><p class="redup">{{ __('Catatan kerja tim NOC') }}</p></div>
                <select class="pilih" id="jenis-aktivitas" aria-label="{{ __('Jenis aktivitas') }}">
                    <option value="">{{ __('Semua') }}</option>
                    <option value="insiden">{{ __('Insiden') }}</option>
                    <option value="tiket">{{ __('Tiket dan jadwal') }}</option>
                    <option value="selesai">{{ __('Selesai') }}</option>
                </select>
            </div>
            <div class="aktivitas" tabindex="0" role="region" aria-label="{{ __('Aktivitas terbaru') }}">
                <ol>
                    @foreach ($aktivitas as [$ikon, $warna, $jenis, $judul, $teks, $waktu])
                        <li data-jenis="{{ $jenis }}">
                            <span @class(['ikon-bulat', "ikon-{$warna}" => $warna])><x-ikon :nama="$ikon" /></span>
                            <div><strong>{{ __($judul) }}</strong><p>{{ __($teks) }}</p></div>
                            <time>{{ $waktu }}</time>
                        </li>
                    @endforeach
                </ol>
            </div>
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
