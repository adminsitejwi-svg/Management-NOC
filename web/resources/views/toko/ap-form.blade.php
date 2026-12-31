{{-- Form tambah / ubah Data AP (js/data-ap-form.js). $ap, $daftar = kode dan nama toko dari Data Toko, $merk --}}
@extends('layout')

@php
    use App\Models\DataAp;
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $nilai = fn (string $k, mixed $awal = '') => is_scalar($v = old($k, $ap->$k ?? $awal)) ? (string) $v : '';
    $centang = fn (string $k) => $errors->any() ? (bool) old($k) : (bool) $ap->$k;
    $judul = __($ap->exists ? 'Edit :a' : 'Form :a', ['a' => __('Data AP')]);
    $data = ['toko' => $daftar->map(fn ($t) => (object) $t->all()), 'kata' => [
        'manual' => __('Lainnya (isi manual)'), 'pilih' => __(':n toko :a dari Data Toko. Pilih kode atau namanya, pasangannya terisi otomatis.'),
        'isi' => __('Isi kode dan nama tokonya manual.'), 'kosong' => __('Data Toko :a masih kosong, jadi kode dan nama toko diisi manual.'), 'buka' => __('Buka AP :a'),
    ]];
    $foto = ['foto_kondisi' => 'link_kondisi', 'foto_sn' => 'link_sn'];
@endphp

@section('judul', $judul)

@push('kepala')
    @foreach (['css/rak-dc.css', 'css/toko.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    <script src="{{ $berkas('js/data-ap-form.js') }}" defer></script>
@endpush

@section('isi')
    <div class="rak-dc tk">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon is-biru"><x-ikon :nama="$ap->exists ? 'sunting' : 'antena'" /></span>
            <div>
                <h1>{{ $judul }}</h1>
                <p>{{ __('Pendataan pemasangan AP di toko Alfamidi dan Lawson') }}</p>
            </div>
            <div class="tk-tombol"><a href="{{ route('data-ap') }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a></div>
        </div>

        @if ($errors->any())
            <div class="rak-galat tk-galat" role="alert">
                {{ __('Periksa kembali isian berikut:') }}
                <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form class="rak-panel" id="tk-form" method="post" enctype="multipart/form-data" action="{{ $ap->exists ? route('data-ap.perbarui', $ap->id) : route('data-ap.simpan') }}">
            @csrf
            @if ($ap->exists) @method('put') @endif

            <div class="rak-isian">
                <div><label for="f-nama_support">{{ __('Nama Support') }} <b>*</b></label><input id="f-nama_support" name="nama_support" maxlength="100" required value="{{ $nilai('nama_support', auth()->user()->name) }}"></div>
                <div><label for="f-tanggal">{{ __('Tanggal') }} <b>*</b></label><input type="date" id="f-tanggal" name="tanggal" required value="{{ $nilai('tanggal', now('Asia/Jakarta')->toDateString()) }}"></div>

                <h2 class="penuh">{{ __('Toko') }}</h2>
                <div class="penuh">
                    <label for="f-toko">{{ __('Toko') }} <b>*</b></label>
                    <select id="f-toko" name="toko" required>@foreach (DataAp::TOKO as $t => $model)<option @selected($nilai('toko', 'Lawson') === $t)>{{ $t }}</option>@endforeach</select>
                </div>
                {{-- Isi dropdown mengikuti toko yang dipilih (js/data-ap-form.js); yang dikirim selalu isian teksnya. --}}
                @foreach (['kode_toko' => [50, '-- Pilih Kode Toko --'], 'nama_toko' => [150, '-- Pilih Nama Toko --']] as $k => [$maks, $pilih])
                    <div>
                        <label for="f-{{ $k }}">{{ __(DataAp::KOLOM[$k]) }} <b>*</b></label>
                        <select id="f-{{ $k }}" aria-describedby="kabar-toko" data-pilih="{{ __($pilih) }}"></select>
                        <input class="ap-manual" name="{{ $k }}" maxlength="{{ $maks }}" autocomplete="off" placeholder="{{ __('Tulis di sini') }}" aria-label="{{ __(DataAp::KOLOM[$k]) }}: {{ __('Lainnya (isi manual)') }}" value="{{ $k === 'nama_toko' ? ($nilai($k) ?: ($daftar[$ap->toko][$ap->kode_toko] ?? '')) : $nilai($k) }}" hidden>
                    </div>
                @endforeach
                <small class="penuh" id="kabar-toko" role="status"></small>

                <h2 class="penuh">Access Point</h2>
                <div><label for="f-merk">{{ __('Merk AP') }} <b>*</b></label><input id="f-merk" name="merk" maxlength="100" required list="daftar-merk" autocomplete="off" value="{{ $nilai('merk') }}"></div>
                <datalist id="daftar-merk">@foreach ($merk as $m)<option value="{{ $m }}"></option>@endforeach</datalist>
                <div><label for="f-sn_ap">{{ __('SN AP 1') }} <b>*</b></label><input id="f-sn_ap" name="sn_ap" maxlength="100" required autocomplete="off" value="{{ $nilai('sn_ap') }}"></div>
                @foreach ($foto as $k => $link)
                    <fieldset class="tk-dok">
                        <legend>{{ __(DataAp::KOLOM[$k]) }}</legend>
                        <label for="f-{{ $k }}">{{ __('Upload Foto') }}</label>
                        <input type="file" id="f-{{ $k }}" name="{{ $k }}" accept=".jpg,.jpeg,.png" data-format="{{ __(':attribute harus berupa foto JPG atau PNG.', ['attribute' => __(DataAp::KOLOM[$k])]) }}" data-besar="{{ __(':attribute maksimal berukuran 5 MB.', ['attribute' => __(DataAp::KOLOM[$k])]) }}">
                        <small>{{ __('JPG atau PNG, maksimal 5 MB.') }}</small>
                        @if ($ap->$k)
                            <div class="tk-berkas"><p>
                                <a href="{{ route('data-ap.berkas', [$ap->id, $k]) }}" target="_blank" rel="noopener"><x-ikon nama="gambar" /> {{ __('Foto saat ini') }}</a>
                                <label><input type="checkbox" name="hapus_{{ $k }}" value="1" @checked(old("hapus_{$k}"))> {{ __('Hapus foto') }}</label>
                            </p></div>
                        @endif
                        <label for="f-{{ $link }}">{{ __('Link Google Drive') }}</label>
                        <input type="url" id="f-{{ $link }}" name="{{ $link }}" maxlength="500" autocomplete="off" value="{{ $nilai($link) }}">
                    </fieldset>
                @endforeach

                <h2 class="penuh">Whitelist &amp; Remote</h2>
                <div class="penuh ap-ceklis">
                    @foreach (['whitelist_edc', 'whitelist_pdt'] as $k)
                        <label><input type="checkbox" name="{{ $k }}" value="1" @checked($centang($k))> {{ __(DataAp::KOLOM[$k]) }}</label>
                    @endforeach
                </div>
                <div class="penuh ap-remote">
                    <div><label for="f-ip">{{ __('IP Remote AP') }}</label><input id="f-ip" name="ip" maxlength="45" autocomplete="off" inputmode="url" aria-describedby="ket-ip" value="{{ $nilai('ip') }}"></div>
                    <div><label for="f-port">Port</label><input type="number" id="f-port" name="port" min="1" max="65535" value="{{ $nilai('port') }}"></div>
                    <small id="ket-ip">{{ __('Alamat lengkap dengan port boleh ditempel di kolom IP, port-nya terisi otomatis.') }} <a id="ap-coba" target="_blank" rel="noopener noreferrer" hidden></a></small>
                </div>
                <div>
                    <label for="f-status_remote">{{ __('Status Remote') }}</label>
                    <select id="f-status_remote" name="status_remote">
                        <option value="">{{ __('Belum diisi') }}</option>
                        @foreach (DataAp::STATUS as $s)<option value="{{ $s }}" @selected($nilai('status_remote') === $s)>{{ __($s) }}</option>@endforeach
                    </select>
                </div>
                <div class="penuh"><label for="f-keterangan">{{ __('Keterangan') }}</label><textarea id="f-keterangan" name="keterangan" rows="3" maxlength="1000">{{ $nilai('keterangan') }}</textarea></div>
            </div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                <a class="rak-abu" href="{{ route('data-ap') }}">{{ __('Kembali') }}</a>
            </div>
        </form>
    </div>
    <script type="application/json" id="data-form">@json($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
