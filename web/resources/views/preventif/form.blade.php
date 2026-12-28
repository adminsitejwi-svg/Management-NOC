{{-- Form tambah / edit Preventive Maintenance. $s kosong = tambah. --}}
@extends('insiden.kerangka', ['ikon' => $s ? 'sunting' : 'tambah'])

@section('judul', __($s ? 'Edit :x' : 'Tambah :x', ['x' => 'Preventive Maintenance']))

@section('tombol')
    <a class="rak-abu" href="{{ route('preventif') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/survei.css').'?v='.filemtime(public_path('css/survei.css')) }}">
    <script src="{{ asset('js/survei.js').'?v='.filemtime(public_path('js/survei.js')) }}" defer></script>
@endpush

@section('insiden')
    <form class="survei-form" id="form-survei" method="post" action="{{ $s ? route('preventif.ubah', $s) : route('preventif.buat') }}" enctype="multipart/form-data">
        @csrf
        @if ($s) @method('put') @endif

        @include('survei.identitas', ['labelNomor' => 'PM ID'])

        <section class="rak-panel" aria-labelledby="bagian-1">
            <h2 id="bagian-1"><span>1</span> {{ __('Data Pelanggan') }}</h2>
            <div class="rak-isian">
                <div>
                    <label for="nama_pelanggan">{{ __('Nama Pelanggan') }} <b>*</b></label>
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
                <div>
                    <label for="tanggal_pelaksanaan">{{ __('Tanggal Pelaksanaan') }} <b>*</b></label>
                    <input type="date" required max="9999-12-31" value="{{ $teks('tanggal_pelaksanaan', now('Asia/Jakarta')->format('Y-m-d')) }}" {{ $isian('tanggal_pelaksanaan') }}>
                    @include('survei.galat', ['k' => 'tanggal_pelaksanaan'])
                </div>
                <div>
                    <label for="pelaksana">{{ __('Pelaksana') }} <b>*</b></label>
                    <input required maxlength="255" list="saran-pelaksana" autocomplete="off" value="{{ $teks('pelaksana') }}" {{ $isian('pelaksana') }}>
                    @include('survei.galat', ['k' => 'pelaksana'])
                </div>
            </div>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-2">
            <h2 id="bagian-2"><span>2</span> {{ __('Keterangan Instalasi') }}</h2>
            <div class="rak-isian">
                @include('survei.pilihan', ['k' => 'jenis_layanan', 'label' => __('Jenis Layanan'), 'contoh' => __('Sebutkan jenis layanan lainnya')] + $pilihan['jenis_layanan'])
                <div>
                    <label for="layanan">{{ __('Layanan') }} <b>*</b></label>
                    <input required maxlength="200" list="saran-layanan" autocomplete="off" value="{{ $teks('layanan') }}" {{ $isian('layanan') }}>
                    @include('survei.galat', ['k' => 'layanan'])
                </div>
                <div class="penuh">
                    <label for="catatan">{{ __('Catatan') }}</label>
                    <textarea rows="3" maxlength="10000" {{ $isian('catatan') }}>
{{ $teks('catatan') }}</textarea>
                    @include('survei.galat', ['k' => 'catatan'])
                </div>
            </div>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-3">
            <h2 id="bagian-3"><span>3</span> {{ __('Interface Parameter') }}</h2>
            <div class="rak-isian">
                <div class="penuh">
                    <label for="nama_perangkat">{{ __('Nama Perangkat') }}</label>
                    <input maxlength="150" list="saran-nama_perangkat" autocomplete="off" value="{{ $teks('nama_perangkat') }}" {{ $isian('nama_perangkat') }}>
                    @include('survei.galat', ['k' => 'nama_perangkat'])
                </div>
                <div>
                    <label for="mac_address">Mac Address</label>
                    <input maxlength="50" autocomplete="off" value="{{ $teks('mac_address') }}" {{ $isian('mac_address') }}>
                    @include('survei.galat', ['k' => 'mac_address'])
                </div>
                <div>
                    <label for="type_perangkat">Type</label>
                    <input maxlength="150" list="saran-type_perangkat" autocomplete="off" value="{{ $teks('type_perangkat') }}" {{ $isian('type_perangkat') }}>
                    @include('survei.galat', ['k' => 'type_perangkat'])
                </div>
                <div>
                    <label for="tx">Tx</label>
                    <input maxlength="50" autocomplete="off" value="{{ $teks('tx') }}" {{ $isian('tx') }}>
                    @include('survei.galat', ['k' => 'tx'])
                </div>
                <div>
                    <label for="rx">Rx</label>
                    <input maxlength="50" autocomplete="off" value="{{ $teks('rx') }}" {{ $isian('rx') }}>
                    @include('survei.galat', ['k' => 'rx'])
                </div>
            </div>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-4">
            <h2 id="bagian-4"><span>4</span> Resume</h2>
            <div class="rak-isian">
                <div class="penuh">
                    <label for="resume">{{ __('Isi Resume') }}</label>
                    <textarea rows="5" maxlength="15000" {{ $isian('resume') }}>
{{ $teks('resume') }}</textarea>
                    @include('survei.galat', ['k' => 'resume'])
                </div>
                <div>
                    <label for="dibuat_oleh">{{ __('Dibuat Oleh (Teknis)') }}</label>
                    <input maxlength="150" list="saran-dibuat_oleh" autocomplete="off" value="{{ $teks('dibuat_oleh') }}" {{ $isian('dibuat_oleh') }}>
                    @include('survei.galat', ['k' => 'dibuat_oleh'])
                </div>
                <div>
                    <label for="diketahui_oleh">{{ __('Diketahui Oleh') }} (Spv/Mng. Teknis)</label>
                    <input maxlength="150" list="saran-diketahui_oleh" autocomplete="off" value="{{ $teks('diketahui_oleh') }}" {{ $isian('diketahui_oleh') }}>
                    @include('survei.galat', ['k' => 'diketahui_oleh'])
                </div>
            </div>
            <p class="survei-catatan is-bawah">{{ __('Nama tampil di bawah kolom tanda tangan pada dokumen (halaman 2).') }}</p>
        </section>

        <section class="rak-panel" aria-labelledby="bagian-5">
            <h2 id="bagian-5"><span>5</span> {{ __('Lampiran') }}</h2>
            @include('survei.foto', ['ajakan' => __('Klik atau seret foto ke sini')])
        </section>

        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ route('preventif') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
    @foreach ($saran as $k => $isi)
        <datalist id="saran-{{ $k }}">@foreach ($isi as $v)<option value="{{ $v }}"></option>@endforeach</datalist>
    @endforeach
@endsection
