<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BahasaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HakAksesController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\SegeraHadirController;
use App\Http\Middleware\PeriksaAkses;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::redirect('/hosts', '/dashboard'); // alamat lama
Route::redirect('/menu/account-settings', '/profile'); // alamat lama
Route::post('/bahasa', BahasaController::class)->name('bahasa');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verify', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:20,1,cek-kode')->name('verification.verify');
    Route::post('/email/kode-baru', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:10,1,kirim-kode')->name('verification.send');
});

// Setiap halaman di sini diperiksa lewat Hak Akses. Awali nama rute dengan 'route' menunya di config/menu.php.
Route::middleware(['auth', 'verified', PeriksaAkses::class])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfilController::class, 'edit'])->name('profil');
    Route::middleware('throttle:10,1,profil')->group(function () {
        Route::put('/profile/password', [ProfilController::class, 'password'])->name('profil.sandi');
        Route::delete('/profile', [ProfilController::class, 'destroy'])->name('profil.hapus');
    });

    Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna');
    Route::delete('/pengguna/{user}', [PenggunaController::class, 'destroy'])->name('pengguna.hapus');

    Route::get('/hak-akses', [HakAksesController::class, 'index'])->name('hak-akses');
    Route::post('/hak-akses/role', [HakAksesController::class, 'simpanRole'])->name('hak-akses.role.buat');
    Route::put('/hak-akses/role/{role}', [HakAksesController::class, 'simpanRole'])->name('hak-akses.role.ubah');
    Route::delete('/hak-akses/role/{role}', [HakAksesController::class, 'hapusRole'])->name('hak-akses.role.hapus');
    Route::put('/hak-akses/akun/{user}', [HakAksesController::class, 'simpanAkun'])->name('hak-akses.akun');

    Route::get('/menu/{slug}', SegeraHadirController::class)->name('segera-hadir');
});

// Supaya halaman "tidak ditemukan" ikut bahasa yang dipilih.
Route::fallback(fn () => abort(404));
