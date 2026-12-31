{{-- Satu Daily Report, susunannya sama dengan Excel-nya (App\Services\Laporan\ExcelHarian). Kertasnya selalu terang. --}}
@extends('insiden.kerangka', ['ikon' => 'dokumen'])

@php
    use App\Models\DailyReport;

    $l = DailyReport::LABEL;
    $jam = fn (string $m, string $s) => number_format(DailyReport::jam($m, $s), 2);
    $gambar = fn (string $g) => route('daily-report.gambar', [$d, basename($g)]);
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/harian.css').'?v='.filemtime(public_path('css/harian.css')) }}">
@endpush

@section('judul', 'Daily Report')
@section('keterangan', "{$d->nama} - {$d->tanggalTeks()}")

@section('tombol')
    <a class="rak-abu" href="{{ route('daily-report') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-polos" href="{{ route('daily-report.edit', $d) }}"><x-ikon nama="sunting" /> Edit</a>
    <a class="rak-kuning" download href="{{ route('daily-report.excel', $d) }}"><x-ikon nama="unduh" /> Export Excel</a>
@endsection

@section('insiden')
    <section class="hr-lembar" aria-label="Daily Activity" tabindex="0">
        <div class="hr-kertas">
            <h2>Daily Activity Report Template</h2>
            <table>
                <tr>@foreach (['nama', 'departemen', 'jabatan', 'manager', 'tanggal'] as $k)<th>{{ $l[$k] }}</th>@endforeach</tr>
                <tr><td>{{ $d->nama }}</td><td>{{ $d->departemen }}</td><td>{{ $d->jabatan }}</td><td>{{ $d->manager }}</td><td>{{ $d->tanggalTeks() }}</td></tr>
            </table>
            <table>
                <tr><th>{{ $l['shift_mulai'] }}</th><th>{{ $l['shift_selesai'] }}</th><th>Total Hours (auto-calculates)</th><th>{{ $l['lokasi'] }}</th><th>{{ $l['kontak'] }}</th></tr>
                <tr><td>{{ DailyReport::pukul($d->shift_mulai) }}</td><td>{{ DailyReport::pukul($d->shift_selesai) }}</td><td class="hr-hitung">{{ $jam($d->shift_mulai, $d->shift_selesai) }}</td><td>{{ $d->lokasi }}</td><td>{{ $d->kontak }}</td></tr>
            </table>
            <table class="hr-kegiatan">
                <tr><th>{{ $l['kegiatan'] }}</th><th>{{ $l['mulai'] }}</th><th>{{ $l['selesai'] }}</th><th>Duration in minutes <small>(auto-calculates)</small></th><th>{{ $l['catatan'] }}</th></tr>
                @foreach ($d->kegiatan as $k)
                    <tr><td>{{ $k['kegiatan'] }}</td><td>{{ DailyReport::pukul($k['mulai']) }}</td><td>{{ DailyReport::pukul($k['selesai']) }}</td><td class="hr-hitung">{{ $jam($k['mulai'], $k['selesai']) }}</td><td>{{ $k['catatan'] }}</td></tr>
                @endforeach
            </table>
            <h3>{{ $l['ringkasan'] }}</h3>
            <p class="hr-ringkasan">{{ $d->ringkasan }}</p>
            <table class="hr-ttd">
                <tr><th>{{ $l['nama'] }}</th><th>{{ $l['tanda_tangan'] }}</th><th>{{ $l['tanggal'] }}</th></tr>
                <tr><td>{{ $d->nama }}</td><td>@if ($d->tanda_tangan)<img src="{{ $gambar($d->tanda_tangan) }}" alt="{{ $l['tanda_tangan'] }}">@endif</td><td>{{ Carbon\CarbonImmutable::parse($d->tanggal)->format('j-M') }}</td></tr>
            </table>
        </div>
    </section>

    <section class="hr-lembar" aria-label="Lampiran" tabindex="0">
        <div class="hr-kertas hr-lampiran">
            <h2>{{ $d->judulLampiran() }}</h2>
            @if ($d->lampiran)
                <table>
                    @foreach ($d->lampiran as $x)
                        <tr><td>{{ $x['keterangan'] }}</td><td><a href="{{ $gambar($x['gambar']) }}" target="_blank" rel="noopener"><img src="{{ $gambar($x['gambar']) }}" alt="{{ $x['keterangan'] }}" loading="lazy"></a></td></tr>
                    @endforeach
                </table>
            @else
                <p>{{ __('Tanpa lampiran.') }}</p>
            @endif
        </div>
    </section>
@endsection
