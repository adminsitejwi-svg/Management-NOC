{{-- Pilihan bulan atau minggu; dikirim ke server oleh js/downtime.js. --}}
<form method="get" action="{{ route($rute) }}">
    <select name="{{ $satuan }}" id="periode" class="rak-pilih sla-saring" aria-label="{{ __('Periode') }}">
        @foreach ($daftarPeriode as $k => $nama)
            <option value="{{ $k }}" @selected($k === $dipilih)>{{ $nama }}</option>
        @endforeach
        <option value="semua" @selected($dipilih === 'semua')>{{ $semua }}</option>
    </select>
    <noscript><button class="rak-polos">{{ __('Tampilkan') }}</button></noscript>
</form>
