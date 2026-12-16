{{-- Tabel device; isinya digambar js/pemantauan.js supaya status baru langsung terlihat tanpa memuat ulang. --}}
<div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel device') }}">
    <table id="tabel-device">
        <thead><tr></tr></thead>
        <tbody></tbody>
    </table>
</div>
<div class="tabel-kaki">
    <span id="info-tabel" role="status"></span>
    <button type="button" class="tautan" data-halaman="-1"><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
    <button type="button" class="tautan" data-halaman="1">{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
</div>
