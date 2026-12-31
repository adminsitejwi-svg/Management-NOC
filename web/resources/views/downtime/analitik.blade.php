{{-- PDF laporan analitik Monthly Report dan Weekly Report, dibuat App\Services\Laporan\AnalitikGangguan lewat dompdf (tata letaknya tabel, tanpa flex/grid). --}}
@php
    use App\Models\DowntimePelanggan;
    use App\Services\Laporan\AnalitikGangguan;
    use Illuminate\Support\Str;

    $lama = DowntimePelanggan::lama(...);
    $waktu = fn (string $w) => Carbon\CarbonImmutable::parse($w)->format('d/m/Y H:i');
    $kosong = $a['jumlah'] === 0;
    $kartu = [
        [__('Total Gangguan'), $a['jumlah'], __('pada periode ini')],
        [__('Total Downtime'), $lama($a['total']), __('jumlah semua durasi')],
        [__('Rata-rata Durasi'), $lama($a['rata']), __('per gangguan')],
        [__('Gangguan Terlama'), $kosong ? '-' : $lama($a['terlama'][0]->durasi_menit), $kosong ? '-' : Str::limit($a['terlama'][0]->client, 28)],
        [__('Memakai Backup'), $a['backup'], $kosong ? '-' : __(':n% dari total', ['n' => round($a['backup'] / $a['jumlah'] * 100)])],
    ];
    $ringkasan = [];
    if (! $kosong) {
        $ramai = $a['waktu']->sortByDesc('jumlah')->first();
        $ringkasan[] = __(['bulan' => 'Bulan paling banyak gangguan: :x (:n gangguan).', 'minggu' => 'Minggu paling banyak gangguan: :x (:n gangguan).', 'tanggal' => 'Tanggal paling banyak gangguan: :x (:n gangguan).'][$a['per']], ['x' => $ramai['nama'], 'n' => $ramai['jumlah']]);
        $c = $a['client']['baris'][0];
        $ringkasan[] = __('Client dengan downtime terlama: :x, total :d dari :n gangguan.', ['x' => $c['nama'], 'd' => $lama($c['menit']), 'n' => $c['jumlah']]);
        if ($a['vendor']['semua'] > 1) {
            $v = $a['vendor']['baris'][0];
            $ringkasan[] = __('Vendor paling banyak gangguan: :x (:n gangguan, :p% dari total).', ['x' => $v['nama'], 'n' => $v['jumlah'], 'p' => round($v['jumlah'] / $a['jumlah'] * 100)]);
        }
        $p = $a['problem']['baris'][0];
        if ($p['jumlah'] > 1) {
            $ringkasan[] = __('Problem paling sering: :x (:n kali).', ['x' => Str::limit($p['nama'], 90), 'n' => $p['jumlah']]);
        }
    }
    $batang = [
        'vendor' => 'Gangguan per Vendor', 'layanan' => 'Gangguan per Jenis Layanan',
        'client' => 'Downtime per Client', 'solver' => 'Gangguan per Solver',
    ];
    // Satu batang saja tidak membandingkan apa pun, jadi tidak digambar.
    $batang = array_filter($batang, fn (string $k) => $a[$k]['semua'] > 1, ARRAY_FILTER_USE_KEY);
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $judul }} - {{ $periode }}</title>
<style>
    @page { margin: 32pt 36pt 44pt; }
    body { margin: 0; color: #191919; font-family: Helvetica, sans-serif; font-size: 9pt; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; text-align: left; vertical-align: top; }
    h1 { margin: 0; font-size: 17pt; line-height: 1.2; }
    h2 { margin: 0 0 2pt; font-size: 10.5pt; }
    p, ul { margin: 0; }
    .redup { color: #666; font-size: 8pt; }
    .kop { margin-bottom: 14pt; border-bottom: 1.5pt solid #257de0; }
    .kop td { padding-bottom: 10pt; }
    .kartu { margin: 0 -6pt 12pt; width: 535pt; border-collapse: separate; border-spacing: 6pt 0; }
    .kartu td { width: 20%; padding: 8pt 7pt; border: .75pt solid #dfe3e8; border-radius: 5pt; }
    .kartu b { display: block; margin: 2pt 0; font-size: 10.5pt; line-height: 1.3; white-space: nowrap; }
    .blok { margin-bottom: 14pt; page-break-inside: avoid; }
    .blok img { width: 100%; margin-top: 4pt; }
    .ringkas { padding: 8pt 11pt; border-radius: 5pt; background: #f2f7fd; }
    .ringkas ul { padding-left: 11pt; }
    .dua > tbody > tr > td { width: 50%; }
    .dua > tbody > tr > td:first-child { padding-right: 11pt; }
    .dua > tbody > tr > td + td { padding-left: 11pt; }
    .batang { margin-top: 5pt; table-layout: fixed; }
    .batang td { padding: 2.5pt 0; font-size: 8.5pt; vertical-align: middle; }
    .batang .nama { width: 36%; padding-right: 6pt; }
    .batang .nilai { width: 29%; padding-left: 5pt; white-space: nowrap; }
    .batang i { display: block; height: 9pt; border-radius: 0 3pt 3pt 0; background: #257de0; }
    .penuh .nama { width: 56%; } .penuh .nilai { width: 13%; }
    .daftar { table-layout: fixed; }
    .daftar th { padding: 5pt 4pt; border-bottom: 1pt solid #b5b5b5; font-size: 8pt; }
    .daftar td { padding: 4pt; border-bottom: .5pt solid #e7e7e7; font-size: 8pt; }
    .daftar tr { page-break-inside: avoid; }
</style>
</head>
<body>
    <table class="kop"><tr>
        <td>
            <h1>{{ $judul }}</h1>
            <p>{{ __('Periode :x', ['x' => $periode]) }}@foreach ($saring as $k => $v) &nbsp;|&nbsp; {{ $k }}: {{ $v }}@endforeach</p>
            <p class="redup">{{ __('Dicetak :x', ['x' => $dicetak]) }}</p>
        </td>
        <td style="width: 150pt; text-align: right"><img src="{{ $logo }}" style="width: 145pt" alt=""></td>
    </tr></table>

    <table class="kartu"><tr>
        @foreach ($kartu as [$nama, $angka, $catatan])
            <td><span class="redup">{{ $nama }}</span><b>{{ $angka }}</b><span class="redup">{{ $catatan }}</span></td>
        @endforeach
    </tr></table>

    @if ($kosong)
        <p class="ringkas">{{ __('Belum ada gangguan pada periode ini.') }}</p>
    @else
        <div class="blok ringkas">
            <h2>{{ __('Ringkasan') }}</h2>
            <ul>@foreach ($ringkasan as $r)<li>{{ $r }}</li>@endforeach</ul>
        </div>

        @foreach ([['grafikJumlah', ['tanggal' => 'Jumlah Gangguan per Tanggal', 'minggu' => 'Jumlah Gangguan per Minggu', 'bulan' => 'Jumlah Gangguan per Bulan'], 'Banyaknya gangguan yang mulai pada waktu itu'], ['grafikDurasi', ['tanggal' => 'Durasi Downtime per Tanggal (jam)', 'minggu' => 'Durasi Downtime per Minggu (jam)', 'bulan' => 'Durasi Downtime per Bulan (jam)'], 'Total jam downtime, dihitung pada waktu mulai gangguannya']] as [$k, $namaGrafik, $catatan])
            <div class="blok">
                <h2>{{ __($namaGrafik[$a['per']]) }}</h2>
                <p class="redup">{{ __($catatan) }}</p>
                <img src="{{ $a[$k] }}" alt="">
            </div>
        @endforeach

        @foreach (array_chunk($batang, 2, true) as $pasangan)
            <table class="dua blok"><tr>
                @foreach ($pasangan as $k => $judul)
                    <td>@include('downtime.analitik_batang', ['g' => $a[$k], 'judul' => __($judul)])</td>
                @endforeach
                @if (count($pasangan) === 1)<td></td>@endif
            </tr></table>
        @endforeach

        @if ($a['problem']['semua'] > 1)
            <div class="blok penuh">@include('downtime.analitik_batang', ['g' => $a['problem'], 'judul' => __('Problem Paling Sering')])</div>
        @endif

        <h2>{{ __($a['jumlah'] > 10 ? '10 Gangguan Terlama' : 'Gangguan dari yang Terlama') }}</h2>
        <table class="daftar">
            <thead><tr><th style="width: 4%">No</th><th style="width: 21%">Client</th><th style="width: 11%">Vendor</th><th style="width: 14.5%">Start Time</th><th style="width: 14.5%">Finish Time</th><th style="width: 13%">{{ __('Durasi') }}</th><th>Problem</th></tr></thead>
            <tbody>
                @foreach ($a['terlama'] as $d)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ Str::limit($d->client, 60) }}</td><td>{{ Str::limit($d->vendor, 40) }}</td><td>{{ $waktu($d->start_time) }}</td><td>{{ $waktu($d->finish_time) }}</td><td>{{ $d->durasi() }}</td><td>{{ Str::limit(Str::squish($d->problem), 120) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
