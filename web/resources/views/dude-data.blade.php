{{-- Alamat dan kata untuk js/dude-data.js; dipakai halaman The Dude dan peta di dashboard. --}}
<script type="application/json" id="data-dude">{!! json_encode([
    'alamat' => ['data' => route('dude.data'), 'ikon' => route('dude.ikon', ['nama' => 'IKON'])],
    'bahasa' => app()->getLocale() === 'en' ? 'en-GB' : 'id-ID',
    'satuan' => app()->getLocale() === 'en' ? ['d', 'h', 'min', 's'] : ['hari', 'jam', 'menit', 'detik'],
    'kata' => collect(['Data belum bisa diperbarui:', 'Sesi berakhir. Muat ulang halaman ini.', 'Data server: :t (:n detik lalu)', 'Tidak ada yang down', 'Tidak ada device', 'down sebagian',
        'terlama :a · terbaru :b', 'Sejak :t', 'Downtime terlama', 'Downtime terbaru', ':a dari :b device up'])->mapWithKeys(fn ($k) => [$k => __($k)]),
], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
