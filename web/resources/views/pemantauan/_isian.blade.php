{{-- Satu isian teks di form device: $k, $label, $maks, $wajib. --}}
<label><span>{{ __($label) }}@if ($wajib) <em>*</em>@endif</span>
    <input name="{{ $k }}" value="{{ $nilai($k) }}" maxlength="{{ $maks }}" @required($wajib) @if (isset($saran[$k])) list="saran-{{ $k }}" @endif @error($k) aria-invalid="true" aria-describedby="galat-{{ $k }}" @enderror>
    @error($k)<small class="galat" id="galat-{{ $k }}">{{ $message }}</small>@enderror
    @isset($saran[$k])<datalist id="saran-{{ $k }}">@foreach ($saran[$k] as $x)<option value="{{ $x }}">@endforeach</datalist>@endisset
</label>
