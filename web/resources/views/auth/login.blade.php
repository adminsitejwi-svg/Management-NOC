@extends('auth.layout')

@section('judul', __('Login'))
@section('pembuka', __('Welcome Back'))
@section('judul-form', __('Sign in to your account'))
@section('penjelasan', __('Masuk untuk mengakses sistem operasional jaringan.'))

@section('isi')
    <form method="post" action="{{ route('login') }}">
        @csrf
        <x-isian nama="email" :label="__('Email')" tipe="email" :placeholder="__('Masukkan email')" autocomplete="username" autofocus />
        <x-isian nama="password" :label="__('Password')" :placeholder="__('Masukkan password')" tipe="password" autocomplete="current-password" />

        <div class="baris baris-masuk">
            <label class="centang"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> {{ __('Ingat saya') }}</label>
            <span>{{ __('Belum punya akun?') }} <a href="{{ route('register') }}">{{ __('Daftar') }}</a></span>
        </div>

        <button class="tombol">{{ __('Sign In') }} <x-ikon nama="panah" /></button>
    </form>
    <p class="aman">{{ __('Secure internal access') }}</p>
@endsection
