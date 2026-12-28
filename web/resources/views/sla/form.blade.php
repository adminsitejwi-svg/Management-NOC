{{-- Form tambah / edit satu halaman data (HalamanDataController). $id kosong = tambah. --}}
@extends('sla.kerangka')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $judul = __($id ? 'Edit :x' : 'Tambah :x', ['x' => __($h['judul'])]);
@endphp

@section('judul', $judul)

@section('sla')
    <div class="rak-dc sla">
        <div class="rak-kepala">
            <span class="rak-kepala-ikon"><x-ikon :nama="$h['ikon']" /></span>
            <div><h1>{{ $judul }}</h1></div>
            <a class="rak-abu" href="{{ route($rute.'.halaman', $halaman) }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>

        <form class="rak-panel" id="form-sla" method="post" action="{{ $id ? route($rute.'.ubah', [$halaman, $id]) : route($rute.'.buat', $halaman) }}" @if (in_array('berkas', array_column($h['kolom'], 'jenis'), true)) enctype="multipart/form-data" @endif>
            @csrf
            @if ($id) @method('put') @endif
            <div class="rak-isian">
                @foreach ($h['kolom'] as $nama => $k)
                    @continue($k['otomatis'] ?? false)
                    @php
                        $ada = $k['jenis'] === 'berkas' && ($data[$nama] ?? null);
                        $wajib = ! ($k['kosong'] ?? false) && ! $ada;
                        $nilai = old($nama, $data[$nama] ?? '');
                        $atribut = new Illuminate\View\ComponentAttributeBag(array_filter([
                            'id' => $nama, 'name' => $nama, 'required' => $wajib,
                            'aria-invalid' => $errors->has($nama) ? 'true' : null, 'aria-describedby' => $errors->has($nama) ? "galat-{$nama}" : null,
                        ]));
                    @endphp
                    <div @class(['penuh' => ($k['penuh'] ?? false) || in_array($k['jenis'], ['area', 'berkas'], true)])>
                        <label for="{{ $nama }}">{{ __($k['label']) }} @isset($k['satuan'])<span>({{ __($k['satuan']) }})</span>@endisset @if ($wajib)<b>*</b>@endif @if ($k['jenis'] === 'berkas')<span>(PDF, PNG, JPG, DOCX, XLSX - {{ __('maks.') }} 10 MB)</span>@endif</label>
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
                                @if ($k['jenis'] === 'relasi' && ! $pilihan && isset($induk[$nama]))
                                    <small>{{ __('Belum ada pilihan.') }} <a href="{{ route($rute.'.tambah', $induk[$nama]) }}">{{ __('Tambah :x', ['x' => __($semua[$induk[$nama]]['judul'])]) }}</a></small>
                                @endif
                                @break
                            @case('berkas')
                                <input type="file" accept=".pdf,.png,.jpg,.jpeg,.docx,.xlsx" {{ $atribut }}>
                                @if ($ada)
                                    <div class="sla-berkas"><a href="{{ route($rute.'.berkas', $id) }}" target="_blank" rel="noopener"><x-ikon nama="klip" /> {{ __('Lihat dokumen saat ini') }}</a></div>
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
                                <input type="number" inputmode="decimal" min="{{ $k['min'] ?? 0 }}" @if ($k['jenis'] === 'desimal') max="100" @elseif (isset($k['maks'])) max="{{ $k['maks'] }}" @endif step="{{ $k['jenis'] === 'angka' ? 1 : '0.01' }}" value="{{ $nilai }}" {{ $atribut }}>
                        @endswitch
                        @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                @isset($h['info'])<p class="penuh sla-info"><x-ikon nama="info" /> {{ __($h['info']) }}</p>@endisset
            </div>
            <div class="rak-dialog-aksi">
                <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
                <a class="rak-abu" href="{{ route($rute.'.halaman', $halaman) }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
            </div>
        </form>
    </div>
@endsection
