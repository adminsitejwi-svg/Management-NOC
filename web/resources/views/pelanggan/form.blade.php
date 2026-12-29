{{-- Form tambah / edit pelanggan; tampilannya sama dengan form Downtime Retail. $p kosong = tambah. --}}
@extends('insiden.kerangka', ['ikon' => $p ? 'sunting' : 'tambah'])

@php
    $kembali = route('pelanggan', array_filter(['vendor' => $p?->nama_vendor ?? $vendor]));
    $isian = fn (string $k, bool $wajib = true) => new Illuminate\View\ComponentAttributeBag(array_filter([
        'id' => $k, 'name' => $k, 'required' => $wajib,
        'aria-invalid' => $errors->has($k) ? 'true' : null, 'aria-describedby' => $errors->has($k) ? "galat-{$k}" : null,
    ]));
@endphp

@section('judul', __($p ? 'Edit :x' : 'Tambah :x', ['x' => __('Data Pelanggan')]))

@section('tombol')
    <a class="rak-abu" href="{{ $kembali }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@section('insiden')
    <form class="rak-panel" method="post" action="{{ $p ? route('pelanggan.ubah', $p) : route('pelanggan.buat') }}">
        @csrf
        @if ($p) @method('put') @endif
        <div class="rak-isian">
            <div>
                <label for="nama_vendor">{{ __('Nama Vendor') }} <b>*</b></label>
                <input type="text" maxlength="150" list="saran-vendor" autocomplete="off" value="{{ old('nama_vendor', $p?->nama_vendor ?? $vendor) }}" {{ $isian('nama_vendor') }}>
                <datalist id="saran-vendor">@foreach ($saran as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
                @error('nama_vendor')<p class="sla-galat" id="galat-nama_vendor">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="cid">CID <b>*</b></label>
                <input type="text" maxlength="100" autocomplete="off" value="{{ old('cid', $p?->cid) }}" {{ $isian('cid') }}>
                @error('cid')<p class="sla-galat" id="galat-cid">{{ $message }}</p>@enderror
            </div>
            <div class="penuh">
                <label for="note">{{ __('Note') }}</label>
                <textarea rows="4" maxlength="5000" {{ $isian('note', false) }}>{{ old('note', $p?->note) }}</textarea>
                @error('note')<p class="sla-galat" id="galat-note">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ $kembali }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
@endsection
