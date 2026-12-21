{{-- Form tambah / edit Incident Report. $l kosong = tambah. --}}
@extends('insiden.kerangka', ['ikon' => $l ? 'sunting' : 'tambah'])

@php
    use App\Services\Insiden\Surat;

    $kronologi = array_values(array_filter((array) old('baris', $kronologi), 'is_array')) ?: [['waktu' => '', 'informasi' => '']];
    $pilihan = old('perusahaan', $l->perusahaan ?? '');
    $isian = fn (string $nama) => new Illuminate\View\ComponentAttributeBag(array_filter([
        'id' => $nama, 'name' => $nama,
        'aria-invalid' => $errors->has($nama) ? 'true' : null, 'aria-describedby' => $errors->has($nama) ? "galat-{$nama}" : null,
    ]));
@endphp

@section('judul', __($l ? 'Edit :x' : 'Tambah :x', ['x' => 'Incident Report']))

@section('tombol')
    <a class="rak-abu" href="{{ route('insiden') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@push('kepala')
    <script src="{{ asset('js/insiden.js').'?v='.filemtime(public_path('js/insiden.js')) }}" defer></script>
@endpush

@section('insiden')
    <form class="rak-panel" id="form-insiden" method="post" action="{{ $l ? route('insiden.ubah', $l) : route('insiden.buat') }}" enctype="multipart/form-data">
        @csrf
        @if ($l) @method('put') @endif
        <div class="rak-isian">
            <div>
                <label for="nomor">{{ __('ID Report') }}</label>
                <input id="nomor" value="{{ $nomor }}" readonly>
                @unless ($l)<small>{{ __('Dibuat otomatis saat disimpan.') }}</small>@endunless
            </div>
            <div>
                <label for="status">{{ __('Status') }} <b>*</b></label>
                <select required {{ $isian('status') }}>
                    @foreach (App\Models\LaporanInsiden::STATUS as $s)
                        <option value="{{ $s }}" @selected(old('status', $l->status ?? '') === $s)>{{ __($s) }}</option>
                    @endforeach
                </select>
                @error('status')<p class="sla-galat" id="galat-status">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="pelanggan">{{ __('Nama Pelanggan') }} <b>*</b></label>
                <input required maxlength="150" autocomplete="off" value="{{ old('pelanggan', $l->pelanggan ?? '') }}" placeholder="PT. Dharma Satya Nusantara" {{ $isian('pelanggan') }}>
                @error('pelanggan')<p class="sla-galat" id="galat-pelanggan">{{ $message }}</p>@enderror
                <small>{{ __('Menjadi judul surat: Incident Report (nama pelanggan).') }}</small>
            </div>
            <div>
                <label for="perusahaan">{{ __('Perusahaan') }} <b>*</b></label>
                <select required {{ $isian('perusahaan') }}>
                    <option value="">{{ __('-- Pilih :x --', ['x' => __('Perusahaan')]) }}</option>
                    @foreach (array_keys(Surat::PERUSAHAAN) as $p)
                        <option value="{{ $p }}" data-logo="{{ asset(Surat::logo($p)) }}" @selected($pilihan === $p)>{{ $p }}</option>
                    @endforeach
                </select>
                @error('perusahaan')<p class="sla-galat" id="galat-perusahaan">{{ $message }}</p>@enderror
                <img class="insiden-logo" id="logo" alt="" hidden>
            </div>

            <div class="penuh insiden-kronologi">
                <h2>{{ __('Kronologi') }}</h2>
                @error('baris')<p class="sla-galat">{{ $message }}</p>@enderror
                <ol id="kronologi">
                    @foreach ($kronologi as $n => $b)
                        @include('insiden.baris', ['n' => $n, 'waktu' => $b['waktu'] ?? '', 'informasi' => $b['informasi'] ?? ''])
                    @endforeach
                </ol>
                <button type="button" class="rak-polos" id="tambah-baris"><x-ikon nama="tambah" /> {{ __('Tambah Baris') }}</button>
                <template id="baris-baru">@include('insiden.baris', ['n' => 'N', 'waktu' => '', 'informasi' => ''])</template>
            </div>

            <div>
                <label for="nama_head">{{ __('Nama Head Of NOC') }} <b>*</b></label>
                <input required maxlength="100" autocomplete="off" value="{{ old('nama_head', $l->nama_head ?? '') }}" {{ $isian('nama_head') }}>
                @error('nama_head')<p class="sla-galat" id="galat-nama_head">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="tanda_tangan">{{ __('Tanda Tangan') }} <span>(PNG, JPG - {{ __('maks.') }} 2 MB)</span></label>
                <input type="file" accept=".png,.jpg,.jpeg" {{ $isian('tanda_tangan') }}>
                @error('tanda_tangan')<p class="sla-galat" id="galat-tanda_tangan">{{ $message }}</p>@enderror
                @if ($l?->tanda_tangan)
                    <div class="sla-berkas">
                        <span>{{ __('Tanda tangan sudah ada. Pilih gambar baru untuk menggantinya.') }}</span>
                        <label><input type="checkbox" id="hapus-ttd" name="hapus_tanda_tangan" value="1"> {{ __('Hapus tanda tangan') }}</label>
                    </div>
                @endif
            </div>
            <div class="penuh insiden-stempel">
                <input type="hidden" name="stempel" value="0">
                <label><input type="checkbox" id="stempel" name="stempel" value="1" @checked(old('stempel', $l->stempel ?? true))> {{ __('Stempel logo perusahaan') }}</label>
                <small>{{ __('Logonya mengikuti perusahaan yang dipilih dan dicetak di belakang tanda tangan.') }}</small>
                <div class="insiden-cap" id="cap">
                    <img id="cap-logo" alt="{{ __('Stempel') }}" hidden>
                    <img id="cap-ttd" alt="{{ __('Tanda Tangan') }}" @if ($ttd) src="{{ $ttd['src'] }}" data-simpan="{{ $ttd['src'] }}" @else hidden @endif>
                </div>
            </div>
            <div class="penuh">
                <label>{{ __('Alamat') }}</label>
                <p class="sla-info"><x-ikon nama="gedung" /> {{ implode(', ', Surat::ALAMAT) }}</p>
                <small>{{ __('Alamat dan jabatan Head Of NOC tetap untuk semua perusahaan.') }}</small>
            </div>
        </div>
        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ route('insiden') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
@endsection
