@extends('pemantauan.kerangka', [
    'isi' => ['sensor' => [
        'alamat' => route('pemantauan.sensor.data', [$d['id'], $sensor]), 'device' => $d['id'], 'induk' => $d['hostname'],
        'port' => ctype_digit($sensor), 'kanal' => $kanal, 'tab' => $aktif,
    ], 'history' => [
        'alamat' => route('pemantauan.history', [$d['id'], $sensor]), 'cetak' => route('pemantauan.history.cetak', [$d['id'], $sensor]), 'perusahaan' => $pt ?? '',
    ]],
    'kata' => ['Memuat data...', 'Ke data paling awal', 'Geser ke kiri', 'Perbesar', 'Tampilan awal', 'Perkecil', 'Geser ke kanan', 'Ke data terbaru', 'Jumlah baris per halaman',
        'Belum ada data dalam 5 menit terakhir.', 'Belum ada data untuk rentang ini. Data terkumpul otomatis dari hasil polling.', 'Data sensor gagal dimuat. Muat ulang halaman ini.',
        'Halaman pertama', 'Halaman sebelumnya', 'Halaman berikutnya', 'Halaman terakhir',
        'Rentang', 'per detik', 'Mengambil data per detik...', 'Diperbarui tiap detik selama halaman ini terbuka.', 'Diperbarui tiap 10 detik selama halaman ini terbuka.', 'Data gagal diambil, dicoba lagi...',
        'Data history gagal dimuat.', 'Tanggal belum valid', 'Isi tanggal mulai dan akhir. Tanggal mulai tidak boleh setelah tanggal akhir.'],
])

@php $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)); @endphp

@section('judul', $nama.' - '.$d['hostname'])

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pemantauan-sensor.css') }}">
    <script src="{{ $berkas('js/grafik-garis.js') }}" defer></script>
    <script src="{{ $berkas('js/pemantauan-sensor.js') }}" defer></script>
    <link rel="stylesheet" href="{{ $berkas('css/laporan-sensor.css') }}">
    <script src="{{ $berkas('js/laporan-sensor.js') }}" defer></script>
    <script src="{{ $berkas('js/pemantauan-history.js') }}" defer></script>
@endpush

@section('pantau')
    <div class="pengguna-kartu sd" id="sd" style="--sd-status:#808282;--sd-tulis:#fff">
        <div class="sd-judul">
            <span class="sd-ic" id="sdIc" aria-hidden="true">?</span>
            <h1>Sensor <b>{{ $nama }}</b></h1>
            <a href="{{ $kembali }}" class="tombol" title="{{ $d['hostname'] }}"><x-ikon nama="kiri" /> {{ __('Kembali') }}</a>
        </div>

        <div class="sd-tab" role="tablist">
            @foreach ($tab as $k => $label)
                <button type="button" role="tab" data-tab="{{ $k }}" aria-controls="{{ $k === 'history' ? 'sdHistory' : 'sdIsi' }}" aria-selected="{{ $k === $aktif ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>

        <div class="sd-pesan">Last Message: <b id="sdPesan">{{ __('Memuat data...') }}</b></div>
        <div class="sd-info" id="sdInfo"></div>
        <div id="sdIsi" role="tabpanel" @if ($aktif === 'history') hidden @endif></div>
        @include('pemantauan._history')
    </div>
    @include('pemantauan._history_ekspor')
@endsection
