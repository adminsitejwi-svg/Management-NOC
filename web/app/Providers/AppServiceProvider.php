<?php

namespace App\Providers;

use App\Services\MenuSamping;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sidebar hanya memuat halaman yang boleh dibuka akun ini.
        // Dipakai sidebar dan navbar di semua halaman setelah login.
        View::composer('layout', fn ($view) => $view->with([
            'bagianMenu' => app(MenuSamping::class)->untuk(auth()->user(), $view->getData()),
            // Lonceng berisi notifikasi alert, jadi hak aksesnya mengikuti halaman Alert.
            'lonceng' => auth()->user()->bisaMembuka(['slug' => 'analisis-trafik']),
        ]));

        // Dijalankan bersamaan oleh "php artisan dev" atau "composer run dev".
        DevCommands::register('cd ../rust-service && cargo run --release', 'rust')->orange();

        // Belum dipakai: aplikasi ini tidak memakai antrean maupun Vite.
        DevCommands::except('queue', 'vite');
    }
}
