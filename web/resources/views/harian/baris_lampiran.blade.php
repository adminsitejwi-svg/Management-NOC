{{-- Satu lampiran. $x['lama'] = nama berkas yang sudah tersimpan. --}}
@php $lama = in_array($x['lama'] ?? null, $punya, true) ? $x['lama'] : null; @endphp
<li>
    <div class="rak-isian">
        <label>{{ __('Keterangan') }} <b>*</b><textarea name="lampiran[{{ $i }}][keterangan]" rows="3" maxlength="1000" required>{{ is_string($x['keterangan'] ?? null) ? $x['keterangan'] : '' }}</textarea></label>
        <div>
            <label>{{ $lama ? __('Ganti gambar') : __('Gambar') }} <span>(PNG, JPG - {{ __('maks.') }} 5 MB)</span> @if (! $lama)<b>*</b>@endif<input type="file" name="lampiran[{{ $i }}][gambar]" accept=".png,.jpg,.jpeg" @required(! $lama)></label>
            @if ($lama)<input type="hidden" name="lampiran[{{ $i }}][lama]" value="{{ $lama }}">@endif
            <img class="hr-pratinjau" alt="" @if ($lama) src="{{ route('daily-report.gambar', [$d, $lama]) }}" @else hidden @endif>
        </div>
    </div>
    @foreach (['keterangan', 'gambar', 'lama'] as $k)@error("lampiran.{$i}.{$k}")<p class="sla-galat">{{ $message }}</p>@enderror @endforeach
    <button type="button" class="hr-hapus" data-hapus><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
</li>
