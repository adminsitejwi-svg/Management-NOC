{{-- Saringan bulan di browser (js/sla.js). --}}
<select class="rak-pilih sla-saring" data-saring="bulan" aria-label="{{ __('Bulan') }}">
    <option value="">{{ __('Semua Bulan') }}</option>
    @foreach ($daftarBulan as $k => $nama)<option value="{{ $k }}">{{ $nama }}</option>@endforeach
</select>
