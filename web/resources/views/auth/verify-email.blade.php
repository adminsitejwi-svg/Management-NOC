@extends('auth.layout')

@section('judul', __('Verifikasi email'))
@section('pembuka', __('Satu langkah lagi'))
@section('judul-form', __('Masukkan kode verifikasi'))
@section('penjelasan')
    {!! __('Kode 6 angka dikirim ke :email. Periksa juga folder spam.', ['email' => '<strong>'.e(auth()->user()->email).'</strong>']) !!}
@endsection

@section('isi')
    @if ($galatKirim)
        <p class="pesan pesan-gagal" role="alert">{{ $galatKirim }}</p>
    @endif
    @include('auth._info-log')

    <form method="post" action="{{ route('verification.verify') }}" id="form-kode" data-sisa="{{ $sisa }}">
        @csrf
        <x-isian nama="kode" :label="__('Kode verifikasi')" class="kode" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="000000" autofocus />
        <p class="hitung" id="hitung">{!! __('Kode berlaku :waktu lagi', ['waktu' => '<b>'.sprintf('%d:%02d', intdiv($sisa, 60), $sisa % 60).'</b>']) !!}</p>
        <p class="galat hitung" id="habis" role="alert" hidden>{{ __('Waktu habis. Minta kode baru untuk melanjutkan.') }}</p>
        <button class="tombol" id="tombol-kode">{{ __('Verifikasi') }}</button>
    </form>

    <div class="baris baris-kode">
        <form method="post" action="{{ route('verification.send') }}">
            @csrf
            <button class="tombol-teks">{{ __('Kirim kode baru') }}</button>
        </form>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button class="tombol-teks">{{ __('Keluar') }}</button>
        </form>
    </div>
    <script src="{{ asset('js/verifikasi.js') }}?v={{ filemtime(public_path('js/verifikasi.js')) }}" defer></script>
@endsection
