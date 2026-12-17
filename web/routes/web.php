<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BahasaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HakAksesController;
use App\Http\Controllers\PemantauanController;
use App\Http\Controllers\PemantauanJudulController;
use App\Http\Controllers\PemantauanSensorController;
use App\Http\Controllers\PemantauanZteController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\SegeraHadirController;
use App\Http\Controllers\TopologiController;
use App\Http\Middleware\PeriksaAkses;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::redirect('/hosts', '/dashboard'); // alamat lama
Route::redirect('/menu/account-settings', '/profile'); // alamat lama
Route::redirect('/menu/network-monitoring', '/network-monitoring'); // alamat lama
Route::redirect('/menu/network-topology', '/network-topology'); // alamat lama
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

    Route::prefix('network-monitoring')->controller(PemantauanController::class)->group(function () {
        Route::get('/', 'index')->name('pemantauan');
        Route::get('/status', 'status')->name('pemantauan.status');
        Route::post('/tes', 'tes')->middleware('throttle:30,1,tes-snmp')->name('pemantauan.tes');

        Route::get('/device/tambah', 'tambah')->name('pemantauan.tambah');
        Route::post('/device', 'simpan')->name('pemantauan.buat');
        Route::get('/device/{device}', 'detail')->whereNumber('device')->name('pemantauan.detail');
        Route::get('/device/{device}/ubah', 'ubah')->whereNumber('device')->name('pemantauan.ubah');
        Route::put('/device/{device}', 'simpan')->whereNumber('device')->name('pemantauan.simpan');
        Route::delete('/device/{device}', 'hapus')->whereNumber('device')->name('pemantauan.hapus');
        Route::post('/device/{device}/poll', 'poll')->whereNumber('device')->middleware('throttle:30,1,poll-snmp')->name('pemantauan.poll');
        Route::get('/pt/{pt}', 'pt')->name('pemantauan.pt');
    });
    Route::prefix('network-monitoring/pt/{pt}')->controller(PemantauanJudulController::class)->group(function () {
        Route::post('/judul', 'simpan')->name('pemantauan.judul.buat');
        Route::put('/judul/{judul}', 'simpan')->whereNumber('judul')->name('pemantauan.judul.ubah');
        Route::delete('/judul/{judul}', 'hapus')->whereNumber('judul')->name('pemantauan.judul.hapus');
        Route::post('/device', 'tempatkan')->name('pemantauan.tempatkan');
    });
    Route::prefix('network-monitoring/device/{device}')->whereNumber('device')->controller(PemantauanSensorController::class)->group(function () {
        Route::get('/sensor', 'daftar')->name('pemantauan.sensor');
        Route::get('/grafik', 'grafik')->name('pemantauan.grafik');
        Route::get('/sensor/{sensor}', 'detail')->name('pemantauan.sensor.detail');
        Route::get('/sensor/{sensor}/data', 'data')->name('pemantauan.sensor.data');
        Route::get('/sensor/{sensor}/history', 'history')->name('pemantauan.history');
        Route::get('/sensor/{sensor}/history/cetak', 'cetak')->name('pemantauan.history.cetak');
    });

    Route::prefix('network-monitoring/netmon-zte')->controller(PemantauanZteController::class)->group(function () {
        Route::get('/', 'index')->name('pemantauan.zte');
        Route::prefix('{device}')->whereNumber('device')->group(function () {
            Route::post('/akun', 'akun')->middleware('throttle:10,1,akun-olt')->name('pemantauan.zte.akun');
            Route::get('/pon', 'pon')->name('pemantauan.zte.pon');
            Route::get('/onu', 'onu')->name('pemantauan.zte.onu');
            Route::post('/nama', 'nama')->name('pemantauan.zte.nama');
            Route::get('/detail', 'detail')->name('pemantauan.zte.detail');
            Route::get('/riwayat', 'riwayat')->name('pemantauan.zte.riwayat');
            Route::get('/live', 'live')->name('pemantauan.zte.live');
        });
    });

    Route::prefix('network-topology')->controller(TopologiController::class)->group(function () {
        Route::get('/', 'index')->name('topologi');
        Route::post('/', 'buat')->name('topologi.buat');
        Route::post('/import', 'import')->name('topologi.import');
        Route::prefix('{topologi}')->whereNumber('topologi')->group(function () {
            Route::get('/', 'lihat')->name('topologi.lihat');
            Route::put('/', 'ubah')->name('topologi.ubah');
            Route::delete('/', 'hapus')->name('topologi.hapus');
            Route::get('/editor', 'editor')->name('topologi.editor');
            Route::post('/diagram', 'diagram')->name('topologi.diagram');
            Route::get('/gambar', 'gambar')->name('topologi.gambar');
            Route::get('/unduh', 'unduh')->name('topologi.unduh');
        });
    });

    Route::get('/menu/{slug}', SegeraHadirController::class)->name('segera-hadir');
});

// Supaya halaman "tidak ditemukan" ikut bahasa yang dipilih.
Route::fallback(fn () => abort(404));
