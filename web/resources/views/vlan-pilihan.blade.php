{{-- Dropdown yang bisa diisi manual: yang dikirim selalu isian teksnya, dropdown hanya mengisinya (js/vlan.js, js/toko-form.js). --}}
<select id="{{ $id }}" data-pilih @required($wajib)>
    <option value="">{{ $kosong }}</option>
    @foreach ($opsi as $o)<option>{{ $o }}</option>@endforeach
    <option value="__manual__">{{ __('Lainnya (isi manual)') }}</option>
</select>
<input name="{{ $nama }}" maxlength="{{ $maks }}" placeholder="{{ __('Tulis di sini') }}" aria-label="{{ __('Lainnya (isi manual)') }}" autocomplete="off" hidden>
