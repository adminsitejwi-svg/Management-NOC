{{-- Form tambah / edit Pengiriman Perangkat. $p kosong = tambah. --}}
@extends('insiden.kerangka', ['ikon' => $p ? 'sunting' : 'tambah'])

@php
    use App\Http\Controllers\PengirimanController;
    use App\Models\PengirimanPerangkat;

    $nilai = fn (string $nama) => old($nama, $data[$nama] ?? '');
    $isian = fn (string $nama, bool $wajib = true) => new Illuminate\View\ComponentAttributeBag(array_filter([
        'id' => $nama, 'name' => $nama, 'required' => $wajib,
        'aria-invalid' => $errors->has($nama) ? 'true' : null, 'aria-describedby' => $errors->has($nama) ? "galat-{$nama}" : null,
    ]));
    $pilihan = [
        'perangkat' => ['Perangkat', PengirimanPerangkat::PERANGKAT],
        'ekspedisi' => ['Ekspedisi', PengirimanPerangkat::EKSPEDISI],
    ];
@endphp

@section('judul', __($p ? 'Edit :x' : 'Tambah :x', ['x' => __('Pengiriman Perangkat')]))

@section('tombol')
    <a class="rak-abu" href="{{ route('pengiriman') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@section('insiden')
    <form class="rak-panel" id="form-pengiriman" method="post" enctype="multipart/form-data" action="{{ $p ? route('pengiriman.ubah', $p) : route('pengiriman.buat') }}">
        @csrf
        @if ($p) @method('put') @endif
        <div class="rak-isian">
            <div>
                <label for="nomor_resi">{{ __('Nomor Resi') }}</label>
                <input type="text" maxlength="100" autocomplete="off" value="{{ $nilai('nomor_resi') }}" {{ $isian('nomor_resi', false) }}>
                @error('nomor_resi')<p class="sla-galat" id="galat-nomor_resi">{{ $message }}</p>@enderror
                <small>{{ __('Wajib diisi, kecuali untuk Kurir Internal.') }}</small>
            </div>
            <div>
                <label for="tanggal_kirim">{{ __('Tanggal Kirim') }} <b>*</b></label>
                <input type="date" value="{{ $nilai('tanggal_kirim') }}" {{ $isian('tanggal_kirim') }}>
                @error('tanggal_kirim')<p class="sla-galat" id="galat-tanggal_kirim">{{ $message }}</p>@enderror
            </div>
            @foreach (['pengirim' => 'Pengirim', 'penerima' => 'Penerima'] as $nama => $label)
                <div>
                    <label for="{{ $nama }}">{{ __($label) }} <span>(PIC)</span> <b>*</b></label>
                    <input type="text" maxlength="100" autocomplete="off" value="{{ $nilai($nama) }}" {{ $isian($nama) }}>
                    @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @foreach (['asal' => 'Asal', 'tujuan' => 'Tujuan'] as $nama => $label)
                <div>
                    <label for="{{ $nama }}">{{ __($label) }} <b>*</b></label>
                    <input type="text" maxlength="50" autocomplete="off" value="{{ $nilai($nama) }}" {{ $isian($nama) }}>
                    @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @foreach ($pilihan as $nama => [$label, $daftar])
                <div>
                    <label for="{{ $nama }}">{{ __($label) }} <b>*</b></label>
                    <select {{ $isian($nama) }}>
                        <option value="">{{ __('-- Pilih :x --', ['x' => __($label)]) }}</option>
                        @foreach ($daftar as $d)
                            <option value="{{ $d }}" @selected($nilai($nama) === $d)>{{ __($d) }}</option>
                        @endforeach
                    </select>
                    @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div class="penuh">
                <label for="status">{{ __('Status') }} <b>*</b></label>
                <select {{ $isian('status') }}>
                    @foreach (PengirimanPerangkat::STATUS as $s)
                        <option value="{{ $s }}" @selected($nilai('status') === $s)>{{ __($s) }}</option>
                    @endforeach
                </select>
                @error('status')<p class="sla-galat" id="galat-status">{{ $message }}</p>@enderror
            </div>
            <div class="penuh">
                <label for="keterangan">{{ __('Keterangan') }}</label>
                <textarea rows="3" maxlength="5000" {{ $isian('keterangan', false) }}>{{ $nilai('keterangan') }}</textarea>
                @error('keterangan')<p class="sla-galat" id="galat-keterangan">{{ $message }}</p>@enderror
            </div>
            @foreach (PengirimanPerangkat::BUKTI as $nama => [$label, $ekstensi])
                <div>
                    <label for="{{ $nama }}">{{ __($label) }} <span>({{ PengirimanController::daftarJenis($ekstensi) }} - {{ __('maks.') }} 10 MB)</span></label>
                    <input type="file" accept=".{{ implode(',.', $ekstensi) }}" {{ $isian($nama, false) }}>
                    @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                    @if ($p?->$nama)
                        <div class="sla-berkas">
                            <a href="{{ route('pengiriman.bukti', [$p, $nama]) }}" target="_blank" rel="noopener"><x-ikon nama="klip" /> {{ __('Lihat berkas saat ini') }}</a>
                            <label><input type="checkbox" name="hapus_{{ $nama }}" value="1"> {{ __('Hapus berkas') }}</label>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ route('pengiriman') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
@endsection
