{{-- Satu isian teks di form device: $k, $label, $maks, $wajib. --}}
<label><span>{{ __($label) }}@if ($wajib) <em>*</em>@endif</span>
    <input name="{{ $k }}" value="{{ $nilai($k) }}" maxlength="{{ $maks }}" @required($wajib) @error($k) aria-invalid="true" aria-describedby="galat-{{ $k }}" @enderror>
    @error($k)<small class="galat" id="galat-{{ $k }}">{{ $message }}</small>@enderror
</label>
