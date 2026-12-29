{{-- Form tambah / edit gangguan. $d kosong = tambah. Durasi dihitung js/downtime.js, dihitung ulang saat disimpan. --}}
@extends('insiden.kerangka', ['ikon' => $d ? 'sunting' : 'tambah'])

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $nilai = fn (string $k) => old($k, str_contains($k, 'time') || str_contains($k, 'backup') ? str_replace(' ', 'T', substr((string) $d?->$k, 0, 16)) : $d?->$k);
    $isian = fn (string $k, bool $wajib = true) => new Illuminate\View\ComponentAttributeBag(array_filter([
        'id' => $k, 'name' => $k, 'required' => $wajib,
        'aria-invalid' => $errors->has($k) ? 'true' : null, 'aria-describedby' => $errors->has($k) ? "galat-{$k}" : null,
    ]));
    $kembali = route($rute, array_filter(['vendor' => $d?->vendor ?? $vendor, 'bulan' => $d ? substr($d->start_time, 0, 7) : null]));
    $waktu = [
        ['Waktu Gangguan', '', true, ['start_time' => 'Start Time', 'finish_time' => 'Finish Time']],
        ['Using Backup', 'opsional, kosongkan bila tidak pakai backup', false, ['backup_start' => 'Start Time', 'backup_finish' => 'Finish Time']],
    ];
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/downtime.css') }}">
    <script src="{{ $berkas('js/downtime.js') }}" defer></script>
@endpush

@section('judul', __($d ? 'Edit :x' : 'Tambah :x', ['x' => __('Data Gangguan')]))

@section('tombol')
    <a class="rak-abu" href="{{ $kembali }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@section('insiden')
    <form class="rak-panel" id="form-downtime" method="post" action="{{ $d ? route("{$rute}.ubah", $d->id) : route("{$rute}.buat") }}">
        @csrf
        @if ($d) @method('put') @endif
        <div class="rak-isian">
            @foreach (['client' => ['Client', 150], 'jenis_layanan' => ['Jenis Layanan', 100], 'solver' => ['Solver', 150]] as $k => [$label, $maks])
                <div @class(['penuh' => $k === 'client' && ! $daftarVendor])>
                    <label for="{{ $k }}">{{ __($label) }} <b>*</b></label>
                    <input type="text" maxlength="{{ $maks }}" list="saran-{{ $k }}" autocomplete="off" value="{{ $nilai($k) }}" {{ $isian($k) }}>
                    <datalist id="saran-{{ $k }}">@foreach ($saran[$k] as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
                    @error($k)<p class="sla-galat" id="galat-{{ $k }}">{{ $message }}</p>@enderror
                </div>
                @if ($k === 'client' && $daftarVendor)
                    <div>
                        <label for="vendor">Vendor <b>*</b></label>
                        <select {{ $isian('vendor') }}>
                            <option value="">{{ __('-- Pilih Vendor --') }}</option>
                            @foreach ($daftarVendor as $v)<option @selected(old('vendor', $d?->vendor ?? $vendor) === $v)>{{ $v }}</option>@endforeach
                        </select>
                        @if ($daftarVendor->isEmpty())<small>{{ __('Belum ada vendor. Tambahkan dulu di Data Master > Data Pelanggan.') }}</small>@endif
                        @error('vendor')<p class="sla-galat" id="galat-vendor">{{ $message }}</p>@enderror
                    </div>
                @endif
            @endforeach

            @foreach ($waktu as [$judul, $catatan, $wajib, $kolom])
                <fieldset class="penuh dt-waktu" data-salah="{{ __('Finish Time tidak boleh sebelum Start Time.') }}">
                    <legend>{{ __($judul) }} @if ($catatan)<small>({{ __($catatan) }})</small>@endif</legend>
                    @foreach ($kolom as $k => $label)
                        <div>
                            <label for="{{ $k }}">{{ $label }} <span>(WIB)</span> @if ($wajib)<b>*</b>@endif</label>
                            <input type="datetime-local" value="{{ $nilai($k) }}" {{ $isian($k, $wajib) }}>
                            @error($k)<p class="sla-galat" id="galat-{{ $k }}">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    @foreach (['Duration Hour', 'Duration Minute'] as $n => $label)
                        <div>
                            <label for="durasi-{{ $loop->parent->index }}-{{ $n }}">{{ $label }}</label>
                            <input type="text" id="durasi-{{ $loop->parent->index }}-{{ $n }}" data-durasi readonly tabindex="-1" value="-">
                        </div>
                    @endforeach
                </fieldset>
            @endforeach

            @foreach (['problem' => ['Problem', true], 'action' => ['Action', true], 'note' => ['Note', false]] as $k => [$label, $wajib])
                <div class="penuh">
                    <label for="{{ $k }}">{{ __($label) }} @if ($wajib)<b>*</b>@endif</label>
                    <textarea rows="3" maxlength="5000" {{ $isian($k, $wajib) }}>{{ $nilai($k) }}</textarea>
                    @error($k)<p class="sla-galat" id="galat-{{ $k }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ $kembali }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
@endsection
