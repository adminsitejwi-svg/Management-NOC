{{-- Pilihan bulat dengan "Dll" + isian bebas (js/survei.js). --}}
<div @class(['penuh' => $penuh ?? false])>
    <fieldset class="survei-pilihan" data-lain="{{ $k }}_lain">
        <legend>{{ $label }} <b>*</b></legend>
        @foreach ($opsi as $o)
            <label><input type="radio" name="{{ $k }}" value="{{ $o }}" required @checked($nilai === $o)> {{ $o === 'Dll' ? __('Dll') : $o }}</label>
        @endforeach
    </fieldset>
    <input name="{{ $k }}_lain" id="{{ $k }}_lain" maxlength="100" autocomplete="off" value="{{ $lain }}" placeholder="{{ $contoh }}" aria-label="{{ $contoh }}" @if ($nilai !== 'Dll') hidden @endif>
    @include('survei.galat', ['k' => $k])
    @include('survei.galat', ['k' => $k.'_lain'])
</div>
