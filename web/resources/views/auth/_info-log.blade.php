{{-- Hanya muncul di komputer lokal selama SMTP belum diatur. --}}
@if (app()->isLocal() && config('mail.default') === 'log')
    <p class="pesan" style="margin-top: 16px">{{ __('Mode lokal: email belum dikirim sungguhan. Isinya tertulis di bagian akhir file ini:') }} <code>web/storage/logs/laravel.log</code></p>
@endif
