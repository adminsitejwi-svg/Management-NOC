{{-- Form tambah / edit satu halaman SLA. $id kosong = tambah. --}}
@extends('sla.kerangka')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $judul = __($id ? 'Edit :x' : 'Tambah :x', ['x' => __($h['judul'])]);
@endphp

@section('judul', $judul)

@if ($halaman === 'laporan')
    @push('kepala')
        <script src="{{ $berkas('js/sla-laporan.js') }}" defer></script>
    @endpush
@endif

@section('sla')
    <div class="rak-dc sla">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon :nama="$h['ikon']" /></span>
            <div><h1>{{ $judul }}</h1></div>
            <a class="rak-abu" href="{{ route('sla.halaman', $halaman) }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>

        <form class="rak-panel" id="form-sla" method="post" action="{{ $id ? route('sla.ubah', [$halaman, $id]) : route('sla.buat', $halaman) }}" @if ($halaman === 'kontrak') enctype="multipart/form-data" @endif>
            @csrf
            @if ($id) @method('put') @endif
            <div class="rak-isian">
                @foreach ($h['kolom'] as $nama => $k)
                    @continue($k['jenis'] === 'hitung')
                    @php
                        $wajib = ! ($k['kosong'] ?? false);
                        $nilai = old($nama, $data[$nama] ?? '');
                        $atribut = new Illuminate\View\ComponentAttributeBag(array_filter([
                            'id' => $nama, 'name' => $nama, 'required' => $wajib,
                            'aria-invalid' => $errors->has($nama) ? 'true' : null, 'aria-describedby' => $errors->has($nama) ? "galat-{$nama}" : null,
                        ]));
                    @endphp
                    <div @class(['penuh' => ($k['penuh'] ?? false) || in_array($k['jenis'], ['area', 'berkas'], true)])>
                        <label for="{{ $nama }}">{{ __($k['label']) }} @isset($k['satuan'])<span>({{ __($k['satuan']) }})</span>@endisset @if ($wajib)<b>*</b>@endif @if ($k['jenis'] === 'berkas')<span>(PDF, PNG, JPG - {{ __('maks.') }} 10 MB)</span>@endif</label>
                        @switch($k['jenis'])
                            @case('area')
                                <textarea rows="3" maxlength="5000" {{ $atribut }}>{{ $nilai }}</textarea>
                                @break
                            @case('relasi')
                            @case('pilih')
                                @php($pilihan = $k['jenis'] === 'relasi' ? $relasi[$nama] : (array_is_list($k['pilihan']) ? array_combine($k['pilihan'], $k['pilihan']) : array_map(fn ($p) => __($p), $k['pilihan'])))
                                <select {{ $atribut }}>
                                    <option value="">{{ __('-- Pilih :x --', ['x' => __($k['label'])]) }}</option>
                                    @foreach ($pilihan as $n => $teks)
                                        <option value="{{ $n }}" @selected((string) $nilai === (string) $n)>{{ $teks }}</option>
                                    @endforeach
                                </select>
                                @if ($k['jenis'] === 'relasi' && ! $pilihan)
                                    @php($induk = App\Services\Sla\Halaman::RELASI[$nama][2])
                                    <small>{{ __('Belum ada pilihan.') }} <a href="{{ route('sla.tambah', $induk) }}">{{ __('Tambah :x', ['x' => __(App\Services\Sla\Halaman::semua()[$induk]['judul'])]) }}</a></small>
                                @endif
                                @break
                            @case('berkas')
                                <input type="file" accept=".pdf,.png,.jpg,.jpeg" {{ $atribut }}>
                                @if ($data[$nama] ?? null)
                                    <div class="sla-berkas">
                                        <a href="{{ route('sla.dokumen', $id) }}" target="_blank" rel="noopener"><x-ikon nama="klip" /> {{ __('Lihat dokumen saat ini') }}</a>
                                        <label><input type="checkbox" name="hapus_{{ $nama }}" value="1"> {{ __('Hapus file') }}</label>
                                    </div>
                                @endif
                                @break
                            @case('tanggal')
                                <input type="date" value="{{ $nilai }}" {{ $atribut }}>
                                @break
                            @case('waktu')
                                <input type="datetime-local" value="{{ $nilai }}" {{ $atribut }}>
                                @break
                            @case('teks')
                                <input type="text" maxlength="{{ $k['maks'] }}" autocomplete="off" value="{{ $nilai }}" {{ $atribut }}>
                                @break
                            @default
                                <input type="number" inputmode="decimal" min="{{ $k['min'] ?? 0 }}" @if ($k['jenis'] === 'desimal') max="100" @endif step="{{ $k['jenis'] === 'angka' ? 1 : '0.01' }}" value="{{ $nilai }}" {{ $atribut }}>
                        @endswitch
                        @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                    </div>
                    @if ($halaman === 'laporan' && $nama === 'periode_akhir')
                        <div class="penuh sla-hitung">
                            <button type="button" class="rak-polos" id="hitung" data-alamat="{{ route('sla.hitung') }}" data-gagal="{{ __('Gagal menghitung. Coba lagi.') }}" data-selesai="{{ __('Terisi dari :n tiket. Periksa lagi sebelum disimpan.') }}"><x-ikon nama="segar" /> {{ __('Hitung dari tiket') }}</button>
                            <small id="hasil-hitung" role="status">{{ __('Mengisi angka di bawah dari Gangguan & Tiket pada kontrak dan periode ini.') }}</small>
                        </div>
                    @endif
                @endforeach
                @isset($h['info'])<p class="penuh sla-info"><x-ikon nama="info" /> {{ __($h['info']) }}</p>@endisset
            </div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                <a class="rak-abu" href="{{ route('sla.halaman', $halaman) }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
            </div>
        </form>
    </div>
@endsection
