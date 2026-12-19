{{-- Keluar otomatis bila tidak ada aktivitas. Lamanya SESSION_DIAM_MENIT di .env; 0 = dimatikan. Sisi server: middleware KeluarOtomatis. --}}
@if (config('session.diam') > 0)
    <script src="{{ asset('js/keluar-otomatis.js') }}?v={{ filemtime(public_path('js/keluar-otomatis.js')) }}" data-batas="{{ config('session.diam') * 60 }}"
        data-aktivitas="{{ route('aktivitas') }}" data-keluar="{{ route('logout') }}" data-login="{{ route('login') }}" data-token="{{ csrf_token() }}"></script>
@endif
