{{-- Form tambah / edit Survey Report. $s kosong = tambah. --}}
@extends('insiden.kerangka', ['ikon' => $s ? 'sunting' : 'tambah'])

@php
    if (is_array(old('rek_internal'))) {
        $rek = array_map(fn ($a, $b) => [is_string($a) ? $a : '', is_string($b) ? $b : ''], old('rek_internal'), (array) old('rek_klien'));
    } else {
        $rek = $s->rekomendasi ?? [];
    }
    $rek = $rek ?: ($s ? [['', '']] : [['', ''], ['', ''], ['', '']]);
@endphp

@section('judul', __($s ? 'Edit :x' : 'Tambah :x', ['x' => 'Survey Report']))

@section('tombol')
    <a class="rak-abu" href="{{ route('survei') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
    <script src="{{ asset('js/survei.js').'?v='.filemtime(public_path('js/survei.js')) }}" defer></script>
@endpush

@section('insiden')
    <form class="survei-form" id="form-survei" method="post" action="{{ $s ? route('survei.ubah', $s) : route('survei.buat') }}" enctype="multipart/form-data">
        @csrf
        @if ($s) @method('put') @endif

        @include('survei.identitas', ['labelNomor' => 'Survey ID'])

        <section class="rak-panel" aria-labelledby="bagian-1">
            <h2 id="bagian-1"><span>1</span> {{ __('Data Calon Pelanggan') }}</h2>
            <div class="rak-isian">
                <div>
                    <label for="nama_pelanggan">{{ __('Nama Calon Pelanggan') }} <b>*</b></label>
                    <input required maxlength="200" autocomplete="off" value="{{ $teks('nama_pelanggan') }}" {{ $isian('nama_pelanggan') }}>
                    @include('survei.galat', ['k' => 'nama_pelanggan'])
                </div>
                @include('survei.pilihan', ['k' => 'tipe_bisnis', 'label' => __('Tipe Bisnis'), 'contoh' => __('Sebutkan tipe bisnis lainnya')] + $pilihan['tipe_bisnis'])
                <div class="penuh">
                    <label for="alamat">{{ __('Alamat') }} <b>*</b></label>
                    <textarea rows="2" required maxlength="5000" {{ $isian('alamat') }}>
{{ $teks('alamat') }}</textarea>
                    @include('survei.galat', ['k' => 'alamat'])
                </div>
                <div>
                    <label for="telepon">{{ __('Telepon/HP') }}</label>
                    <input maxlength="50" inputmode="tel" autocomplete="off" pattern="[0-9+\(\)\-\s\/]+" title="{{ __('Telepon/HP hanya boleh berisi angka, spasi, +, -, ( ) dan /.') }}" value="{{ $teks('telepon') }}" {{ $isian('telepon') }}>
                    @include('survei.galat', ['k' => 'telepon'])
                </div>
                <div>
                    <label for="email_pelanggan">Email</label>
                    <input maxlength="255" inputmode="email" autocomplete="off" value="{{ $teks('email_pelanggan') }}" {{ $isian('email_pelanggan') }}>
                    @include('survei.galat', ['k' => 'email_pelanggan'])
                </div>
                <div>
                    <label for="tgl_spk">{{ __('Tgl SPK') }}</label>
                    <input type="date" max="9999-12-31" value="{{ $teks('tgl_spk') }}" {{ $isian('tgl_spk') }}>
                    @include('survei.galat', ['k' => 'tgl_spk'])
                </div>
                <div>
                    <label for="no_spk">{{ __('No. SPK') }}</label>
                    <input maxlength="100" autocomplete="off" value="{{ $teks('no_spk') }}" {{ $isian('no_spk') }}>
                    @include('survei.galat', ['k' => 'no_spk'])
                </div>
                <div class="penuh">
                    <label for="tanggal_pelaksanaan">{{ __('Tanggal Pelaksanaan') }} <b>*</b></label>
                    <input type="date" required max="9999-12-31" value="{{ $teks('tanggal_pelaksanaan', now('Asia/Jakarta')->format('Y-m-d')) }}" {{ $isian('tanggal_pelaksanaan') }}>
                    @include('survei.galat', ['k' => 'tanggal_pelaksanaan'])
                </div>
            </div>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-2">
            <h2 id="bagian-2"><span>2</span> {{ __('Keterangan Survey') }}</h2>
            <div class="rak-isian">
                @include('survei.pilihan', ['k' => 'jenis_layanan', 'label' => __('Jenis Survey'), 'contoh' => __('Sebutkan jenis survey lainnya')] + $pilihan['jenis_layanan'])
                <div>
                    <label for="layanan">{{ __('Layanan') }} <b>*</b></label>
                    <input required maxlength="200" list="saran-layanan" autocomplete="off" value="{{ $teks('layanan') }}" {{ $isian('layanan') }}>
                    @include('survei.galat', ['k' => 'layanan'])
                </div>
                <div class="penuh">
                    <label for="catatan">{{ __('Catatan') }}</label>
                    <textarea rows="6" maxlength="10000" {{ $isian('catatan') }}>
{{ $teks('catatan') }}</textarea>
                    @include('survei.galat', ['k' => 'catatan'])
                    <small>{{ __('Satu poin per baris. Di dokumen otomatis bernomor 1), 2), 3), ...') }}</small>
                </div>
                <div class="penuh" role="group" aria-labelledby="judul-rek">
                    <label id="judul-rek">{{ __('Tabel Sisi Internal/Teknisi & Sisi Klien') }}</label>
                    <ol class="survei-rek" id="rek">
                        @foreach ($rek as [$a, $b])
                            @include('survei.rek', ['a' => $a, 'b' => $b])
                        @endforeach
                    </ol>
                    <template id="rek-baru">@include('survei.rek', ['a' => '', 'b' => ''])</template>
                    @foreach (['rek_internal', 'rek_klien', 'rek_internal.*', 'rek_klien.*'] as $k)
                        @error($k)<p class="sla-galat">{{ $message }}</p>@enderror
                    @endforeach
                    <button type="button" class="rak-polos" id="rek-tambah"><x-ikon nama="tambah" /> {{ __('Tambah Baris') }}</button>
                    <small>{{ __('Baris kosong tidak disimpan. Kalau tidak ada yang diisi, tabelnya tidak tampil di dokumen.') }}</small>
                </div>
            </div>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-3">
            <h2 id="bagian-3"><span>3</span> {{ __('Resume/Rekomendasi') }}</h2>
            <div class="rak-isian">
                <div class="penuh">
                    <label for="resume">{{ __('Isi Resume/Rekomendasi') }}</label>
                    <textarea rows="5" maxlength="15000" {{ $isian('resume') }}>
{{ $teks('resume') }}</textarea>
                    @include('survei.galat', ['k' => 'resume'])
                </div>
            </div>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-foto">
            <h2 id="bagian-foto"><span><x-ikon nama="gambar" /></span> {{ __('Lampiran Foto') }}</h2>
            @include('survei.foto', ['ajakan' => __('Klik atau seret foto ke sini')])
        </section>

        <section class="rak-panel" aria-labelledby="bagian-oleh">
            <h2 id="bagian-oleh"><span><x-ikon nama="orang" /></span> {{ __('Dilaksanakan Oleh') }}</h2>
            <div class="rak-isian">
                <div class="penuh">
                    <label for="pelaksana">{{ __('Nama Pelaksana') }}</label>
                    <input maxlength="255" list="saran-pelaksana" autocomplete="off" value="{{ $teks('pelaksana') }}" {{ $isian('pelaksana') }}>
                    @include('survei.galat', ['k' => 'pelaksana'])
                    <small>{{ __('Tampil di halaman terakhir dokumen, di atas tulisan NOC.') }}</small>
                </div>
            </div>
        </section>

        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ route('survei') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
    @foreach ($saran as $k => $isi)
        <datalist id="saran-{{ $k }}">@foreach ($isi as $v)<option value="{{ $v }}"></option>@endforeach</datalist>
    @endforeach
@endsection
