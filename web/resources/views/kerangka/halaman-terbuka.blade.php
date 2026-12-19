{{-- Tab ditutup = harus login lagi. Sisi server: middleware KeluarSaatDitutup. --}}
@php
    $halamanIni = (new App\Services\HalamanTerbuka(session()->driver()))->catat();
@endphp
<script src="{{ asset('js/halaman-terbuka.js') }}?v={{ filemtime(public_path('js/halaman-terbuka.js')) }}" data-id="{{ $halamanIni['id'] }}" @if ($halamanIni['baru']) data-baru @endif
    data-buka="{{ route('halaman.buka') }}" data-tutup="{{ route('halaman.tutup') }}" data-token="{{ csrf_token() }}"></script>
