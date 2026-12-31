{{-- Form tambah / ubah Data Toko untuk satu koneksi (js/toko-form.js). $rute, $judul, $namaToko, $bagian = fo|modem|vsat, $toko = null kalau baru --}}
@extends('layout')

@php
    use App\Models\DataToko;
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $info = DataToko::BAGIAN[$bagian];
    $nilai = fn (string $k, ?string $awal = '') => is_scalar($v = old($k, $toko->$k ?? $awal)) ? (string) $v : '';
    $perusahaan = array_unique(array_filter([...DataToko::PERUSAHAAN, $toko?->perusahaan]));
    $judulHalaman = __($toko ? 'Edit :a' : 'Form :a', ['a' => $info['nama']]);
@endphp

@section('judul', $judulHalaman.' - '.$judul)

@push('kepala')
    @foreach (['css/rak-dc.css', 'js/leaflet/leaflet.css', 'css/toko.css'] as $f)<link rel="stylesheet" href="{{ $berkas($f) }}">@endforeach
    @foreach (['js/leaflet/leaflet.js', 'js/toko-form.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
@endpush

@section('isi')
    <div class="rak-dc tk">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon is-biru"><x-ikon :nama="$toko ? 'sunting' : 'toko'" /></span>
            <div>
                <h1>{{ $judulHalaman }}</h1>
                <p>{{ $judul }}</p>
            </div>
            <div class="tk-tombol"><a href="{{ route($rute) }}" class="rak-polos"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a></div>
        </div>

        @if ($errors->any())
            <div class="rak-galat tk-galat" role="alert">
                {{ __('Periksa kembali isian berikut:') }}
                <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form class="rak-panel" id="tk-form" method="post" enctype="multipart/form-data" action="{{ $toko ? route($rute.'.perbarui', $toko->id) : route($rute.'.simpan') }}"
            data-besar="{{ __(':a maksimal berukuran 5 MB.') }}" data-format="{{ __(':a harus berformat JPG, PNG, Word (DOC/DOCX), atau PDF.') }}">
            @csrf
            @if ($toko) @method('put') @else <input type="hidden" name="kategori" value="{{ $bagian }}"> @endif

            <div class="rak-isian">
                <div><label for="f-nama_pengisi">{{ __('Nama Pengisi') }} <b>*</b></label><input id="f-nama_pengisi" name="nama_pengisi" maxlength="100" required value="{{ $nilai('nama_pengisi', auth()->user()->name) }}"></div>
                <div>
                    <label for="f-perusahaan">{{ __('Perusahaan') }} <b>*</b></label>
                    <select id="f-perusahaan" name="perusahaan" required>
                        <option value="">{{ __('-- Pilih Perusahaan --') }}</option>
                        @foreach ($perusahaan as $p)<option @selected($nilai('perusahaan') === $p)>{{ $p }}</option>@endforeach
                    </select>
                </div>
                <div><label for="f-tanggal">{{ __('Tanggal') }} <b>*</b></label><input type="date" id="f-tanggal" name="tanggal" required value="{{ $nilai('tanggal', now('Asia/Jakarta')->toDateString()) }}"></div>
                <div><label for="f-toko">{{ __('Toko') }} <b>*</b></label><select id="f-toko" name="toko" required><option>{{ $namaToko }}</option></select></div>
                <div class="penuh" data-nilai="{{ $nilai('branch') }}">
                    <label for="f-branch">Branch <b>*</b></label>
                    @include('vlan-pilihan', ['id' => 'f-branch', 'nama' => 'branch', 'opsi' => DataToko::BRANCH, 'kosong' => __('-- Pilih Branch --'), 'maks' => 100, 'wajib' => true])
                </div>
                <div><label for="f-kode_toko">{{ __('Kode Toko') }} <b>*</b></label><input id="f-kode_toko" name="kode_toko" maxlength="50" required value="{{ $nilai('kode_toko') }}"></div>
                <div><label for="f-nama_toko">{{ __('Nama Toko') }} <b>*</b></label><input id="f-nama_toko" name="nama_toko" maxlength="150" required value="{{ $nilai('nama_toko') }}"></div>

                @foreach ($info['grup'] as $grup => $kolom)
                    <h2 class="penuh">{{ __($grup) }}</h2>
                    @foreach ($kolom as $k)
                        @php
                            [$nama, $jenis, $maks] = DataToko::ISIAN[$k];
                            $wajib = in_array($k, $info['wajib'], true);
                        @endphp
                        @if ($jenis === 'modem')
                            <div class="penuh" data-nilai="{{ $nilai($k) }}">
                                <label for="f-{{ $k }}">{{ __($nama) }} @if ($wajib)<b>*</b>@endif</label>
                                @include('vlan-pilihan', ['id' => "f-{$k}", 'nama' => $k, 'opsi' => DataToko::TIPE_MODEM, 'kosong' => __('-- Pilih Tipe Modem --'), 'maks' => $maks, 'wajib' => $wajib])
                            </div>
                        @elseif ($jenis === 'dok')
                            @php
                                $unggahan = $toko && $toko::berkas($toko->$k);
                                $mode = old("mode_{$k}", $unggahan ? 'file' : 'link') === 'file' ? 'file' : 'link';
                                $link = old("link_{$k}", $unggahan ? '' : $toko?->$k);
                            @endphp
                            <fieldset class="{{ $k === 'sn_ont_fo' ? '' : 'penuh' }} tk-dok" data-mode="{{ $mode }}">
                                <legend>{{ __($nama) }} <small>{{ __('JPG, PNG, Word, PDF. Maksimal 5 MB') }}</small></legend>
                                <div class="tk-cara">
                                    @foreach (['link' => ['sambung', 'Link / Teks'], 'file' => ['unggah', 'Upload File']] as $m => [$ikon, $teks])
                                        <label><input type="radio" name="mode_{{ $k }}" value="{{ $m }}" @checked($mode === $m)><x-ikon :nama="$ikon" /> {{ __($teks) }}</label>
                                    @endforeach
                                </div>
                                <input class="tk-link" name="link_{{ $k }}" maxlength="{{ $maks }}" value="{{ is_scalar($link) ? $link : '' }}" placeholder="{{ __('Tempel link Google Drive atau isi keterangan') }}" aria-label="{{ __($nama) }}: {{ __('Link / Teks') }}">
                                <div class="tk-berkas">
                                    <input type="file" name="{{ $k }}" data-nama="{{ __($nama) }}" accept=".jpg,.jpeg,.png,.doc,.docx,.pdf" aria-label="{{ __($nama) }}: {{ __('Upload File') }}">
                                    @if ($unggahan)
                                        <p>
                                            <a href="{{ route($rute.'.berkas', [$toko->id, $k]) }}" target="_blank" rel="noopener"><x-ikon nama="klip" /> {{ __('File saat ini') }} ({{ strtoupper(pathinfo($toko->$k, PATHINFO_EXTENSION)) }})</a>
                                            <label><input type="checkbox" name="hapus_{{ $k }}" value="1" @checked(old("hapus_{$k}"))> {{ __('Hapus file') }}</label>
                                        </p>
                                        <small>{{ __('Pilih file baru untuk mengganti file saat ini.') }}</small>
                                    @endif
                                </div>
                            </fieldset>
                        @elseif ($jenis === 'area')
                            <div class="penuh">
                                <label for="f-titik">{{ __('Titik Koordinat (Tikor)') }} <b>*</b></label>
                                <small id="ket-titik">{{ __('Isi angka koordinat (latitude, longitude), klik peta, atau geser pin sampai tepat di toko.') }}</small>
                                <div class="tk-titik">
                                    <input id="f-titik" name="titik" maxlength="60" required autocomplete="off" aria-describedby="ket-titik kabar-titik" value="{{ $nilai('titik', $toko?->teksTitik()) }}">
                                    <button type="button" class="rak-polos" id="tk-lokasi"><x-ikon nama="target" /> {{ __('Lokasi Saya') }}</button>
                                </div>
                                <small id="kabar-titik" role="status"></small>
                                <div id="tk-peta" data-kata="{{ json_encode([
                                    'pasang' => __('Titik terpasang. Periksa pin di peta, geser bila belum tepat.'), 'salah' => __('Isi dengan angka koordinat saja, latitude lalu longitude, di wilayah Indonesia. Link tidak bisa dipakai.'),
                                    'https' => __('Lokasi Saya hanya bisa dipakai bila halaman dibuka lewat https.'), 'cari' => __('Mencari lokasi perangkat...'), 'gagal' => __('Lokasi perangkat tidak bisa diambil. Izinkan akses lokasi di browser.'),
                                    'akurat' => __('Lokasi perangkat terpasang, akurasi sekitar :n meter. Geser pin bila belum tepat di toko.'), 'jalan' => __('Peta Jalan'), 'satelit' => __('Satelit'), 'pin' => __('Letak toko'),
                                ]) }}"></div>
                            </div>
                            <div class="penuh"><label for="f-{{ $k }}">{{ __($nama) }}</label><textarea id="f-{{ $k }}" name="{{ $k }}" rows="3" maxlength="{{ $maks }}">{{ $nilai($k) }}</textarea></div>
                        @else
                            <div><label for="f-{{ $k }}">{{ __($nama) }} @if ($wajib)<b>*</b>@endif</label><input id="f-{{ $k }}" name="{{ $k }}" maxlength="{{ $maks }}" @required($wajib) value="{{ $nilai($k) }}" autocomplete="off"></div>
                        @endif
                    @endforeach
                @endforeach
            </div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                <a class="rak-abu" href="{{ route($rute) }}">{{ __('Kembali') }}</a>
            </div>
        </form>
    </div>
@endsection
