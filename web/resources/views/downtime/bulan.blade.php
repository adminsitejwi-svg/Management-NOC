{{-- Pilihan bulan; dikirim ke server oleh js/downtime.js. --}}
<form method="get" action="{{ route($rute) }}">
    @if ($vendor !== '')<input type="hidden" name="vendor" value="{{ $vendor }}">@endif
    <select name="bulan" id="bulan" class="rak-pilih sla-saring" aria-label="{{ __('Periode') }}">
        @foreach ($daftarBulan as $k => $nama)
            <option value="{{ $k }}" @selected($k === $bulan)>{{ $nama }}</option>
        @endforeach
        <option value="semua" @selected($bulan === 'semua')>{{ __('Semua Bulan') }}</option>
    </select>
    <noscript><button class="rak-polos">{{ __('Tampilkan') }}</button></noscript>
</form>
