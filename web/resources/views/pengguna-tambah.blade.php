@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $pilih = (string) old('role_id', $roles->firstWhere('bawaan', true)?->id);
@endphp

@section('judul', __('Tambah akun'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/profil.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/pengguna.css') }}">
    <script src="{{ $berkas('js/auth.js') }}" defer></script>
    <script src="{{ $berkas('js/pengguna-tambah.js') }}" defer></script>
@endpush

@section('isi')
    <div class="pengguna pengguna-tambah">
        <header class="pengguna-judul">
            <span class="ikon-bulat"><x-ikon nama="orang" /></span>
            <div>
                <h1>{{ __('Tambah akun') }}</h1>
                <p class="redup">{{ __('Buat akun baru untuk masuk ke aplikasi ini') }}</p>
            </div>
        </header>

        <form class="pengguna-kartu" method="post" action="{{ route('pengguna.simpan') }}" autocomplete="off">
            @csrf
            <x-isian nama="name" :label="__('Nama')" :placeholder="__('Nama lengkap')" maxlength="100" autocomplete="off" autofocus />
            <x-isian nama="email" :label="__('Email')" tipe="email" placeholder="nama@domain.com" maxlength="190" autocomplete="off" />
            <x-isian nama="password" :label="__('Kata sandi')" tipe="password" :placeholder="__('Minimal 8 karakter')" minlength="8" maxlength="72" autocomplete="new-password" />
            <x-isian nama="password_confirmation" :label="__('Ulangi kata sandi')" tipe="password" minlength="8" maxlength="72" autocomplete="new-password" data-beda="{{ __('Ulangi kata sandi dengan isian yang sama.') }}" />
            <x-isian nama="role_id" :label="__('Role')">
                @foreach ($roles as $r)
                    <option value="{{ $r->id }}" @selected($pilih === (string) $r->id)>{{ $r->label() }}</option>
                @endforeach
            </x-isian>

            <div class="pengguna-aksi">
                <a class="tombol" href="{{ route('pengguna') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
                <button class="tombol tombol-utama"><x-ikon nama="tambah" /> {{ __('Simpan akun') }}</button>
            </div>
        </form>
    </div>
@endsection
