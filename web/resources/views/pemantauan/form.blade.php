@extends('pemantauan.kerangka', [
    'isi' => ['pohon' => $pohon, 'form' => ['tes' => route('pemantauan.tes'), 'id' => $d['id'] ?? null]],
    'kata' => ['Pilih Judul', 'Pilih Judul dulu', 'Tanpa Sub Judul', 'Pilih PT dulu', 'Belum ada judul di PT ini', 'Menghubungi perangkat...'],
])

@php
    use App\Services\Pemantauan\Judul;
    use App\Services\Pemantauan\Perangkat;
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $nilai = fn (string $k, $bawaan = null) => old($k, $d[$k] ?? $bawaan);
    $saklar = fn (string $k) => session()->hasOldInput() ? (bool) old($k) : (bool) ($d[$k] ?? true);
    $pilihCommunity = old('snmp_community_pilih', $adaCommunity ? 'tetap' : ($community ? 'otomatis' : 'manual'));
    $judulHalaman = $d ? __('Ubah Device') : __('Tambah Device');
@endphp

@section('judul', $judulHalaman)

@push('kepala')
    <script src="{{ $berkas('js/pemantauan-form.js') }}" defer></script>
@endpush

@section('pantau')
    <header class="pengguna-judul">
        <span class="ikon-bulat"><x-ikon :nama="$d ? 'ubah' : 'tambah'" /></span>
        <div>
            <h1>{{ $judulHalaman }}</h1>
            <p class="redup">{{ $d ? $d['hostname'].' ('.$d['ip_address'].')' : __('Perangkat langsung dihubungi lewat SNMP setelah disimpan') }}</p>
        </div>
    </header>

    <form class="pantau-form" id="form-device" method="post" action="{{ $d ? route('pemantauan.simpan', $d['id']) : route('pemantauan.buat') }}" autocomplete="off">
        @csrf
        @if ($d) @method('put') @endif
        @if ($zte)<input type="hidden" name="asal" value="zte">@endif

        <section class="pengguna-kartu">
            <h2><x-ikon nama="server" /> {{ __('Informasi Device') }}</h2>
            <div class="tiga">
                @foreach ([['hostname', 'Hostname', 150, true], ['ip_address', 'IP Address', 45, true], ['model', 'Model', 150, false]] as [$k, $label, $maks, $wajib])
                    @include('pemantauan._isian')
                @endforeach

                @foreach (['vendor' => ['Vendor', 'Pilih Vendor', Perangkat::VENDOR], 'device_group' => ['Device Group', 'Pilih Device Group', Perangkat::DEVICE_GROUP]] as $k => [$label, $kosong, $pilihan])
                    @php
                        $isi = (string) $nilai($k, $zte ? ['vendor' => 'ZTE', 'device_group' => 'OLT'][$k] : null);
                        $lain = $isi !== '' && ! in_array($isi, $pilihan, true);
                    @endphp
                    <div class="isian">
                        <label for="pilih-{{ $k }}">{{ $label }} <em>*</em></label>
                        <select name="{{ $k }}" id="pilih-{{ $k }}" required @error($k) aria-invalid="true" @enderror>
                            @if ($isi === '')<option value="">{{ __($kosong) }}</option>@endif
                            @foreach ([...$pilihan, 'Other'] as $p)<option value="{{ $p }}" @selected($p === 'Other' ? $lain : $isi === $p)>{{ $p }}</option>@endforeach
                        </select>
                        <input name="{{ $k }}_lain" value="{{ old($k.'_lain', $lain ? $isi : '') }}" maxlength="100" placeholder="{{ __('Tulis sendiri') }}" aria-label="{{ $label }}: Other" data-lain="{{ $k }}" @required($lain) @if (! $lain) hidden @endif>
                        @error($k)<small class="galat">{{ $message }}</small>@enderror
                    </div>
                @endforeach

                @include('pemantauan._isian', ['k' => 'lokasi', 'label' => 'Lokasi', 'maks' => 255, 'wajib' => false])
            </div>

            <label><span>{{ __('Deskripsi') }}</span><textarea name="deskripsi" rows="3" maxlength="5000">{{ $nilai('deskripsi') }}</textarea></label>
        </section>

        <section class="pengguna-kartu">
            <h2><x-ikon nama="folder" /> {{ __('Penempatan') }}</h2>
            <div class="tiga" id="tempat" data-terpilih="{{ old('judul_id', $judulId) }}">
                <label><span>{{ __('Perusahaan (PT)') }} <em>*</em></span><select name="pt" id="pilih-pt" required>
                    @unless ($pt)<option value="">{{ __('Pilih PT dulu') }}</option>@endunless
                    @foreach (Judul::PT as $slug => $nama)<option value="{{ $slug }}" @selected(old('pt', $pt) === $slug)>{{ $nama }}</option>@endforeach
                </select></label>
                <label><span>{{ __('Judul') }} <em>*</em></span><select data-judul required></select>@error('judul_id')<small class="galat">{{ $message }}</small>@enderror</label>
                <label><span>{{ __('Sub Judul') }}</span><select data-subjudul></select></label>
                <input type="hidden" name="judul_id">
            </div>
        </section>

        <section class="pengguna-kartu">
            <h2><x-ikon nama="gigi" /> {{ __('Konfigurasi SNMP') }}</h2>
            <div class="tiga">
                <label><span>SNMP Version <em>*</em></span><select name="snmp_version">
                    @foreach (Perangkat::SNMP_VERSION as $k => $label)<option value="{{ $k }}" @selected($nilai('snmp_version', 'v2c') === $k)>{{ $label }}</option>@endforeach
                </select></label>
                <label><span>SNMP Port <em>*</em></span><input type="number" name="snmp_port" value="{{ $nilai('snmp_port', 161) }}" min="1" max="65535" required>@error('snmp_port')<small class="galat">{{ $message }}</small>@enderror</label>
                <label><span>Polling Interval ({{ __('detik') }}) <em>*</em></span><input type="number" name="polling_interval" value="{{ $nilai('polling_interval', 60) }}" min="{{ Perangkat::INTERVAL_MIN }}" max="{{ Perangkat::INTERVAL_MAX }}" required>@error('polling_interval')<small class="galat">{{ $message }}</small>@enderror</label>
            </div>

            <div class="tiga">
                <label><span>SNMP Community</span><select name="snmp_community_pilih" id="pilih-community">
                    @if ($adaCommunity)<option value="tetap" @selected($pilihCommunity === 'tetap')>{{ __('Tetap pakai yang tersimpan') }}</option>@endif
                    @if ($community)<option value="otomatis" @selected($pilihCommunity === 'otomatis')>{{ __('Otomatis (coba semua pilihan)') }}</option>@endif
                    @foreach ($community as $i => $c)<option value="preset-{{ $i }}" @selected($pilihCommunity === 'preset-'.$i)>{{ __('Pilihan :n', ['n' => $i + 1]) }} ({{ $c }})</option>@endforeach
                    <option value="manual" @selected($pilihCommunity === 'manual')>{{ __('Isi sendiri') }}</option>
                </select><small class="redup">{{ __('Community disimpan terenkripsi dan tidak pernah ditampilkan lagi.') }}</small></label>
                <label id="kotak-community" @if ($pilihCommunity !== 'manual') hidden @endif><span>{{ __('Community') }}</span><input class="rahasia" name="snmp_community" maxlength="100" autocomplete="off" spellcheck="false">@error('snmp_community')<small class="galat">{{ $message }}</small>@enderror</label>
                <button type="button" class="tombol" id="tes-snmp"><x-ikon nama="colok" /> {{ __('Tes Koneksi SNMP') }}</button>
            </div>
            <div id="hasil-tes" role="status"></div>

            <div class="dua">
                @foreach (['snmp_enabled' => ['Aktifkan SNMP', 'Perangkat dibaca lewat SNMP.'], 'monitoring_enabled' => ['Aktifkan Monitoring', 'Perangkat dibaca otomatis sesuai interval.']] as $k => [$label, $ket])
                    <label class="khusus"><input type="checkbox" class="saklar" name="{{ $k }}" value="1" @checked($saklar($k))><span>{{ __($label) }}<small>{{ __($ket) }}</small></span></label>
                @endforeach
            </div>
        </section>

        <div class="pantau-tombol">
            <a class="tombol" href="{{ $kembali }}">{{ __('Batal') }}</a>
            <button class="tombol tombol-utama"><x-ikon nama="centang" /> {{ __('Simpan') }}</button>
        </div>
    </form>
@endsection
