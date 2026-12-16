@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $waktu = fn ($t) => $t?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') ?? '-';
@endphp

@section('judul', __('Account Settings'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/profil.css') }}">
    <script src="{{ $berkas('js/auth.js') }}" defer></script>
    <script src="{{ $berkas('js/profil.js') }}" defer></script>
@endpush

@section('isi')
    <div class="profil">
        <header class="profil-judul">
            <h1>{{ __('Account Settings') }}</h1>
            <p class="redup">{{ __('Kelola akun dan keamanan login Anda') }}</p>
        </header>

        <section class="profil-kartu profil-saya" aria-label="{{ __('Akun') }}">
            @include('kerangka.avatar')
            <h2>{{ $user->name }}</h2>
            <p class="redup">{{ $user->email }}</p>
            <p class="profil-label"><span class="lencana lencana-baik"><x-ikon nama="centang" /> {{ __('Akun aktif') }}</span> <span class="lencana">{{ $user->role->label() }}</span></p>
            <div class="profil-aksi">
                <a class="tombol tombol-utama" href="#ganti-sandi"><x-ikon nama="kunci" /> {{ __('Ganti kata sandi') }}</a>
                <button type="button" class="tombol tombol-bahaya" id="buka-hapus"><x-ikon nama="sampah" /> {{ __('Hapus akun') }}</button>
            </div>
        </section>

        <div class="profil-isi">
            <section class="profil-kartu">
                <h2><x-ikon nama="kartu" /> {{ __('Informasi akun') }}</h2>
                <dl class="profil-kolom">
                    <div><dt>{{ __('Nama') }}</dt><dd>{{ $user->name }}</dd></div>
                    <div><dt>{{ __('Email') }}</dt><dd>{{ $user->email }}</dd></div>
                    <div><dt>{{ __('Bergabung sejak') }}</dt><dd>{{ $waktu($user->created_at) }}</dd></div>
                    <div><dt>{{ __('Terakhir ganti kata sandi') }}</dt><dd>{{ $waktu($user->password_changed_at) }}</dd></div>
                </dl>
            </section>

            <form class="profil-kartu" method="post" action="{{ route('profil.sandi') }}" id="ganti-sandi">
                @csrf
                @method('put')
                <h2><x-ikon nama="kunci" /> {{ __('Ganti kata sandi') }}</h2>
                <div class="profil-kolom">
                    <x-isian form="sandi" nama="email" :label="__('Email')" tipe="email" :nilai="$user->email" autocomplete="username" />
                    <x-isian form="sandi" nama="current_password" :label="__('Kata sandi lama')" tipe="password" autocomplete="current-password" />
                    <x-isian form="sandi" nama="password" :label="__('Kata sandi baru')" tipe="password" minlength="8" maxlength="72" :placeholder="__('Minimal 8 karakter')" autocomplete="new-password" />
                    <x-isian form="sandi" nama="password_confirmation" :label="__('Ulangi kata sandi baru')" tipe="password" minlength="8" maxlength="72" autocomplete="new-password" data-beda="{{ __('Ulangi kata sandi dengan isian yang sama.') }}" />
                </div>
                <button class="tombol tombol-utama">{{ __('Simpan kata sandi') }}</button>
            </form>
        </div>
    </div>

    <dialog class="dialog" id="dialog-hapus" aria-labelledby="judul-hapus" @if ($errors->hasBag('hapus')) data-buka @endif>
        <form method="post" action="{{ route('profil.hapus') }}">
            @csrf
            @method('delete')
            <h2 id="judul-hapus">{{ __('Hapus akun?') }}</h2>
            <p>{{ __('Akun Anda akan dihapus permanen dan tidak bisa dipakai masuk lagi.') }}</p>
            <x-isian form="hapus" nama="current_password" :label="__('Kata sandi')" tipe="password" autocomplete="current-password" />
            <div class="dialog-aksi">
                <button type="button" class="tombol" id="batal-hapus">{{ __('Batal') }}</button>
                <button class="tombol tombol-bahaya">{{ __('Ya, hapus akun') }}</button>
            </div>
        </form>
    </dialog>
@endsection
