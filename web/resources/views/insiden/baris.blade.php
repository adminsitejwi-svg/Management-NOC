{{-- Satu baris kronologi di form. $n = nomor urut, disusun ulang js/insiden.js setiap baris ditambah, dipindah, atau dihapus. --}}
@php
    $waktu = is_string($waktu) ? $waktu : '';
    $informasi = is_string($informasi) ? $informasi : '';
@endphp
<li>
    <div>
        <label>{{ __('Tanggal Report') }} <span>(WIB)</span> <b>*</b>
            <input type="datetime-local" name="baris[{{ $n }}][waktu]" value="{{ $waktu }}" max="9999-12-31T23:59" required @error("baris.{$n}.waktu") aria-invalid="true" @enderror>
        </label>
        @error("baris.{$n}.waktu")<p class="sla-galat">{{ $message }}</p>@enderror
        <span class="insiden-geser">
            <button type="button" data-geser="-1" title="{{ __('Naikkan') }}" aria-label="{{ __('Naikkan') }}"><x-ikon nama="panah-atas" /></button>
            <button type="button" data-geser="1" title="{{ __('Turunkan') }}" aria-label="{{ __('Turunkan') }}"><x-ikon nama="panah-bawah" /></button>
            <button type="button" data-buang title="{{ __('Hapus baris') }}" aria-label="{{ __('Hapus baris') }}"><x-ikon nama="sampah" /></button>
        </span>
    </div>
    <div>
        <label>{{ __('Informasi') }} <b>*</b>
            <textarea name="baris[{{ $n }}][informasi]" rows="4" maxlength="10000" required @error("baris.{$n}.informasi") aria-invalid="true" @enderror>
{{ $informasi }}</textarea>
        </label>
        @error("baris.{$n}.informasi")<p class="sla-galat">{{ $message }}</p>@enderror
    </div>
</li>
