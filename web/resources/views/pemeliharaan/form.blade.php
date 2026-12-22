{{-- Form tambah / edit Jadwal Pemeliharaan. $j kosong = tambah. --}}
@extends('insiden.kerangka', ['ikon' => $j ? 'sunting' : 'tambah'])

@php
    use App\Models\JadwalPemeliharaan;

    $nilai = fn (string $nama) => old($nama, $data[$nama] ?? '');
    $isian = fn (string $nama, bool $wajib = true) => new Illuminate\View\ComponentAttributeBag(array_filter([
        'id' => $nama, 'name' => $nama, 'required' => $wajib,
        'aria-invalid' => $errors->has($nama) ? 'true' : null, 'aria-describedby' => $errors->has($nama) ? "galat-{$nama}" : null,
    ]));
    $pilihan = [
        'maintenance_type' => ['Jenis Pemeliharaan', JadwalPemeliharaan::JENIS],
        'device_name' => ['Perangkat', JadwalPemeliharaan::PERANGKAT],
    ];
@endphp

@section('judul', __($j ? 'Edit :x' : 'Tambah :x', ['x' => __('Jadwal Pemeliharaan')]))

@section('tombol')
    <a class="rak-abu" href="{{ route('pemeliharaan') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
@endsection

@section('insiden')
    <form class="rak-panel" id="form-pemeliharaan" method="post" action="{{ $j ? route('pemeliharaan.ubah', $j) : route('pemeliharaan.buat') }}">
        @csrf
        @if ($j) @method('put') @endif
        <div class="rak-isian">
            <div class="penuh">
                <label for="maintenance_name">{{ __('Nama Kegiatan') }} <b>*</b></label>
                <input type="text" maxlength="150" autocomplete="off" value="{{ $nilai('maintenance_name') }}" {{ $isian('maintenance_name') }}>
                @error('maintenance_name')<p class="sla-galat" id="galat-maintenance_name">{{ $message }}</p>@enderror
            </div>
            @foreach ($pilihan as $nama => [$label, $daftar])
                <div>
                    <label for="{{ $nama }}">{{ __($label) }} <b>*</b></label>
                    <select {{ $isian($nama) }}>
                        <option value="">{{ __('-- Pilih :x --', ['x' => __($label)]) }}</option>
                        @foreach ($daftar as $p)
                            <option @selected($nilai($nama) === $p)>{{ $p }}</option>
                        @endforeach
                    </select>
                    @error($nama)<p class="sla-galat" id="galat-{{ $nama }}">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div>
                <label for="location">{{ __('Lokasi') }} <b>*</b></label>
                <input type="text" maxlength="150" autocomplete="off" value="{{ $nilai('location') }}" {{ $isian('location') }}>
                @error('location')<p class="sla-galat" id="galat-location">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="technician">{{ __('Teknisi') }} <b>*</b></label>
                <input type="text" maxlength="100" autocomplete="off" value="{{ $nilai('technician') }}" {{ $isian('technician') }}>
                @error('technician')<p class="sla-galat" id="galat-technician">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="scheduled_date">{{ __('Tanggal') }} <b>*</b></label>
                <input type="date" value="{{ $nilai('scheduled_date') }}" {{ $isian('scheduled_date') }}>
                @error('scheduled_date')<p class="sla-galat" id="galat-scheduled_date">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="status">{{ __('Status') }} <b>*</b></label>
                <select {{ $isian('status') }}>
                    @foreach (JadwalPemeliharaan::STATUS as $s)
                        <option @selected($nilai('status') === $s)>{{ $s }}</option>
                    @endforeach
                </select>
                @error('status')<p class="sla-galat" id="galat-status">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="start_time">{{ __('Jam Mulai') }} <span>(WIB)</span> <b>*</b></label>
                <input type="time" value="{{ $nilai('start_time') }}" {{ $isian('start_time') }}>
                @error('start_time')<p class="sla-galat" id="galat-start_time">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="end_time">{{ __('Jam Selesai') }} <span>(WIB)</span> <b>*</b></label>
                <input type="time" value="{{ $nilai('end_time') }}" {{ $isian('end_time') }}>
                @error('end_time')<p class="sla-galat" id="galat-end_time">{{ $message }}</p>@enderror
                <small>{{ __('Lebih awal dari Jam Mulai = selesai hari berikutnya (pekerjaan malam).') }}</small>
            </div>
            <div class="penuh">
                <label for="description">{{ __('Deskripsi Pekerjaan') }} <b>*</b></label>
                <textarea rows="3" maxlength="5000" {{ $isian('description') }}>{{ $nilai('description') }}</textarea>
                @error('description')<p class="sla-galat" id="galat-description">{{ $message }}</p>@enderror
            </div>
            <div class="penuh">
                <label for="notes">{{ __('Catatan') }}</label>
                <textarea rows="3" maxlength="5000" {{ $isian('notes', false) }}>{{ $nilai('notes') }}</textarea>
                @error('notes')<p class="sla-galat" id="galat-notes">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="rak-dialog-aksi">
            <button class="rak-biru"><x-ikon nama="simpan" /> {{ __('Simpan') }}</button>
            <a class="rak-abu" href="{{ route('pemeliharaan') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
        </div>
    </form>
@endsection
