{{-- Form tambah / edit Daily Report. $d kosong = tambah; barisnya ditambah dan dihapus js/harian.js. --}}
@extends('insiden.kerangka', ['ikon' => $d ? 'sunting' : 'tambah'])

@php
    use App\Models\DailyReport;

    $l = DailyReport::LABEL;
    $nilai = fn (string $nama) => old($nama, $data[$nama] ?? '');
    $kembali = $d ? route('daily-report.lihat', $d) : route('daily-report');
    $daftar = function (string $nama, array $bawaan) use ($data) {
        $isi = session()->hasOldInput() ? old($nama, []) : ($data[$nama] ?? $bawaan);

        return is_array($isi) ? array_filter($isi, is_array(...)) : [];
    };
    $kegiatan = $daftar('kegiatan', [[]]) ?: [[]];
    // Yang tersimpan memakai 'gambar' = letak berkasnya; isian lama memakai 'lama' = nama berkasnya saja.
    $lampiran = array_map(fn (array $x) => $x + ['lama' => isset($x['gambar']) && is_string($x['gambar']) ? basename($x['gambar']) : null], $daftar('lampiran', []));
    $punya = array_map(basename(...), array_column($d->lampiran ?? [], 'gambar'));
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/harian.css').'?v='.filemtime(public_path('css/harian.css')) }}">
    <script src="{{ asset('js/harian.js').'?v='.filemtime(public_path('js/harian.js')) }}" defer></script>
@endpush

@section('judul', $d ? 'Edit Daily Report' : __('Tambah :x', ['x' => 'Daily Report']))
@section('keterangan', __('Isinya sama dengan format Excel Daily Report'))

@section('tombol')
    <a class="rak-abu" href="{{ $kembali }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@section('insiden')
    <form class="rak-panel hr-form" id="form-harian" method="post" enctype="multipart/form-data" action="{{ $d ? route('daily-report.ubah', $d) : route('daily-report.buat') }}"
        data-besar="{{ __('Jumlah ukuran semua gambar maksimal 35 MB. Kecilkan atau kurangi gambarnya.') }}" data-gambar="{{ __('Gambar maksimal 5 MB.') }}">
        @csrf
        @if ($d) @method('put') @endif

        <h2>Daily Activity</h2>
        <div class="rak-isian">
            @foreach (['nama' => 150, 'departemen' => 150, 'jabatan' => 150, 'manager' => 150, 'tanggal' => 'date', 'lokasi' => 200, 'shift_mulai' => 'time', 'shift_selesai' => 'time', 'kontak' => 255] as $k => $jenis)
                <div>
                    <label for="{{ $k }}">{{ $l[$k] }} <b>*</b></label>
                    <input id="{{ $k }}" name="{{ $k }}" @if (is_int($jenis)) type="text" maxlength="{{ $jenis }}" @else type="{{ $jenis }}" @endif required value="{{ $nilai($k) }}" @error($k) aria-invalid="true" aria-describedby="galat-{{ $k }}" @enderror>
                    @error($k)<p class="sla-galat" id="galat-{{ $k }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div>
                <label for="total-jam">Total Hours <span>({{ __('otomatis') }})</span></label>
                <input id="total-jam" readonly tabindex="-1" value="-">
            </div>
        </div>

        <h2>{{ $l['kegiatan'] }}</h2>
        @error('kegiatan')<p class="sla-galat">{{ $message }}</p>@enderror
        <ol class="hr-baris" id="kegiatan">
            @foreach ($kegiatan as $i => $x)@include('harian.baris_kegiatan', ['i' => $i, 'x' => $x])@endforeach
        </ol>
        <button type="button" class="rak-polos" data-tambah="kegiatan"><x-ikon nama="tambah" /> {{ __('Tambah Kegiatan') }}</button>

        <h2>{{ __('Tanda Tangan') }}</h2>
        <div class="rak-isian">
            {{-- Nama dan tanggalnya disalin js/harian.js dari isian paling atas, jadi tidak dikirim. --}}
            <div class="penuh hr-tanda">
              <div>
                <label for="nama-ttd">{{ $l['nama'] }} <span>({{ __('otomatis') }})</span></label>
                <input id="nama-ttd" data-salin="nama" readonly tabindex="-1" value="{{ $nilai('nama') }}">
              </div>
              <div>
                <label for="tanda_tangan">{{ $l['tanda_tangan'] }} <span>(PNG, JPG - {{ __('maks.') }} 5 MB)</span></label>
                <input type="file" id="tanda_tangan" name="tanda_tangan" accept=".png,.jpg,.jpeg">
                @error('tanda_tangan')<p class="sla-galat">{{ $message }}</p>@enderror
                @if ($d?->tanda_tangan)
                    <div class="sla-berkas">
                        <img class="hr-ttd-kecil" src="{{ route('daily-report.gambar', [$d, basename($d->tanda_tangan)]) }}" alt="{{ $l['tanda_tangan'] }}">
                        <label><input type="checkbox" name="hapus_tanda_tangan" value="1" @checked(old('hapus_tanda_tangan'))> {{ __('Hapus tanda tangan') }}</label>
                    </div>
                @elseif ($ttdTerakhir)
                    <div class="sla-berkas">
                        <img class="hr-ttd-kecil" src="{{ route('daily-report.gambar', [$ttdTerakhir, basename($ttdTerakhir->tanda_tangan)]) }}" alt="{{ $l['tanda_tangan'] }}">
                        <label class="hr-pakai"><input type="checkbox" name="pakai_tanda_tangan" value="1" @checked(! session()->hasOldInput() || old('pakai_tanda_tangan'))> {{ __('Pakai tanda tangan dari laporan terakhir saya') }}</label>
                    </div>
                @endif
              </div>
              <div>
                <label for="tanggal-ttd">{{ $l['tanggal'] }} <span>({{ __('otomatis') }})</span></label>
                <input type="date" id="tanggal-ttd" data-salin="tanggal" readonly tabindex="-1" value="{{ $nilai('tanggal') }}">
              </div>
            </div>
        </div>

        <h2>{{ __('Lampiran') }}</h2>
        @error('lampiran')<p class="sla-galat">{{ $message }}</p>@enderror
        <ol class="hr-baris" id="lampiran">
            @foreach ($lampiran as $i => $x)@include('harian.baris_lampiran', ['i' => $i, 'x' => $x])@endforeach
        </ol>
        <button type="button" class="rak-polos" data-tambah="lampiran"><x-ikon nama="tambah" /> {{ __('Tambah Lampiran') }}</button>

        <p class="sla-galat" id="hr-galat" role="alert" hidden></p>
        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ $kembali }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>

    <template id="contoh-kegiatan">@include('harian.baris_kegiatan', ['i' => 'NOMOR', 'x' => []])</template>
    <template id="contoh-lampiran">@include('harian.baris_lampiran', ['i' => 'NOMOR', 'x' => []])</template>
@endsection
