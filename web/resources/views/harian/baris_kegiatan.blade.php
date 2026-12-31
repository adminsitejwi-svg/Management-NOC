{{-- Satu Activity / Task. $i = nomor isian, $x = isinya. --}}
@php $teks = fn (string $k) => is_string($x[$k] ?? null) ? $x[$k] : ''; @endphp
<li>
    <div class="rak-isian">
        <label>{{ $l['kegiatan'] }} <b>*</b><textarea name="kegiatan[{{ $i }}][kegiatan]" rows="2" maxlength="2000" required>{{ $teks('kegiatan') }}</textarea></label>
        <label>{{ $l['catatan'] }}<textarea name="kegiatan[{{ $i }}][catatan]" rows="2" maxlength="2000">{{ $teks('catatan') }}</textarea></label>
        <div class="penuh hr-jam">
            <label>{{ $l['mulai'] }} <b>*</b><input type="time" name="kegiatan[{{ $i }}][mulai]" data-mulai required value="{{ $teks('mulai') }}"></label>
            <label>{{ $l['selesai'] }} <b>*</b><input type="time" name="kegiatan[{{ $i }}][selesai]" data-selesai required value="{{ $teks('selesai') }}"></label>
            <label>{{ __('Durasi') }} <span>({{ __('jam') }})</span><input data-durasi readonly tabindex="-1" value="-"></label>
        </div>
    </div>
    @foreach (['kegiatan', 'catatan', 'mulai', 'selesai'] as $k)@error("kegiatan.{$i}.{$k}")<p class="sla-galat">{{ $message }}</p>@enderror @endforeach
    <button type="button" class="hr-hapus" data-hapus><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
</li>
