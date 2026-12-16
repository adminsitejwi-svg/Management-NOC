@extends('auth.layout')

@section('judul', __('Daftar akun'))
@section('pembuka', __('Mulai di sini'))
@section('judul-form', __('Buat akun'))
@section('penjelasan', __('Isi data Anda. Kode verifikasi dikirim ke email.'))

@section('isi')
    <form class="rapat" method="post" action="{{ route('register') }}">
        @csrf
        <x-isian nama="name" :label="__('Nama')" :placeholder="__('Nama lengkap')" maxlength="100" autocomplete="name" autofocus />
        <x-isian nama="email" :label="__('Email')" tipe="email" placeholder="nama@domain.com" maxlength="190" autocomplete="username" />
        <x-isian nama="password" :label="__('Kata sandi')" tipe="password" :placeholder="__('Minimal 8 karakter')" minlength="8" maxlength="72" autocomplete="new-password" />
        <x-isian nama="password_confirmation" :label="__('Ulangi kata sandi')" tipe="password" minlength="8" maxlength="72" autocomplete="new-password" />

        <button class="tombol">{{ __('Daftar') }}</button>
    </form>
    <p class="pindah">{{ __('Sudah punya akun?') }} <a href="{{ route('login') }}">{{ __('Masuk') }}</a></p>
@endsection
