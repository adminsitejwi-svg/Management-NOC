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
        // Dipakai sidebar dan lonceng di semua halaman setelah login. Isi lonceng masih kosong.
        View::composer('layout', fn ($view) => $view->with([
            'bagianMenu' => app(MenuSamping::class)->untuk(auth()->user()),
            // Nanti: ['Hari ini' => [['id', 'ikon', 'warna', 'judul', 'teks', 'waktu', 'menu' => slug]], 'Sebelumnya' => [...]]
            'kabar' => [],
        ]));

        // Dijalankan bersamaan oleh "php artisan dev" atau "composer run dev".
        DevCommands::register('cd ../rust-service && cargo run --release', 'rust')->orange();

        // Belum dipakai: aplikasi ini tidak memakai antrean maupun Vite.
        DevCommands::except('queue', 'vite');
    }
}
