{{-- 'form' = nama kelompok galat; perlu diisi kalau satu halaman punya beberapa form. --}}
@props(['nama', 'label', 'tipe' => 'text', 'nilai' => null, 'form' => 'default'])
@php
    $galat = $errors->getBag($form)->first($nama);
    $id = $form === 'default' ? $nama : "{$form}-{$nama}";
    $isi = $form === 'default' || $errors->hasBag($form) ? old($nama, $nilai) : $nilai;
@endphp
<div @class(['isian', 'isian-galat' => $galat])>
    <label for="{{ $id }}">{{ $label }}</label>
    <div class="kotak">
        @if ($slot->isNotEmpty())
            <select id="{{ $id }}" name="{{ $nama }}" required {{ $attributes }}
                @if ($galat) aria-invalid="true" aria-describedby="{{ $id }}-galat" @endif>{{ $slot }}</select>
        @else
            <input id="{{ $id }}" name="{{ $nama }}" type="{{ $tipe }}" required {{ $attributes }}
                @if ($tipe !== 'password') value="{{ $isi }}" @endif
                @if ($galat) aria-invalid="true" aria-describedby="{{ $id }}-galat" @endif>
        @endif
        @if ($tipe === 'password')
            <button type="button" class="mata" aria-controls="{{ $id }}" aria-pressed="false"
                aria-label="{{ __('Tampilkan :nama', ['nama' => Str::lower($label)]) }}" title="{{ __('Tampilkan kata sandi') }}" data-tampil="{{ __('Tampilkan kata sandi') }}" data-sembunyi="{{ __('Sembunyikan kata sandi') }}">
                <x-ikon nama="mata" class="mata-buka" />
                <x-ikon nama="mata-tutup" class="mata-tutup" />
            </button>
        @endif
    </div>
    @if ($galat)
        <p class="galat" id="{{ $id }}-galat">{{ $galat }}</p>
    @endif
</div>
