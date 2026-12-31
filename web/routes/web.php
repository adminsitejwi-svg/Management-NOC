<?php

use App\Http\Controllers\AksesPerangkatController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AlfamidiController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BahasaController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataApController;
use App\Http\Controllers\DowntimeController;
use App\Http\Controllers\DowntimeCorporateController;
use App\Http\Controllers\DudeController;
use App\Http\Controllers\FtpController;
use App\Http\Controllers\HakAksesController;
use App\Http\Controllers\HalamanTerbukaController;
use App\Http\Controllers\InsidenController;
use App\Http\Controllers\InstallationReportController;
use App\Http\Controllers\InterkoneksiController;
use App\Http\Controllers\IpAddressController;
use App\Http\Controllers\LawsonController;
use App\Http\Controllers\LinkGdocController;
use App\Http\Controllers\ModulController;
use App\Http\Controllers\MonthlyReportController;
use App\Http\Controllers\NetMonController;
use App\Http\Controllers\PapanTugasController;
use App\Http\Controllers\PemantauanController;
use App\Http\Controllers\PemantauanJudulController;
use App\Http\Controllers\PemantauanSensorController;
use App\Http\Controllers\PemantauanZteController;
use App\Http\Controllers\PemeliharaanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\PengirimanController;
use App\Http\Controllers\PreventiveMaintenanceController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\RakDcController;
use App\Http\Controllers\SegeraHadirController;
use App\Http\Controllers\SopController;
use App\Http\Controllers\SurveyReportController;
use App\Http\Controllers\TopologiController;
use App\Http\Controllers\TrafikController;
use App\Http\Controllers\TroubleshootReportController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VlanController;
use App\Http\Controllers\WikiController;
use App\Http\Middleware\JagaDataPortal;
use App\Http\Middleware\KeluarOtomatis;
use App\Http\Middleware\KeluarSaatDitutup;
use App\Http\Middleware\PeriksaAkses;
use App\Models\DataToko;
use App\Services\Sinkron;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::redirect('/hosts', '/dashboard'); // alamat lama
Route::redirect('/menu/account-settings', '/profile'); // alamat lama
Route::redirect('/menu/network-monitoring', '/network-monitoring'); // alamat lama
Route::redirect('/menu/network-topology', '/network-topology'); // alamat lama
Route::redirect('/menu/infrastructure', '/infrastructure'); // alamat lama
Route::redirect('/menu/traffic-analytics', '/traffic-analytics'); // alamat lama
Route::redirect('/menu/standard-operating-procedures', '/standard-operating-procedures'); // alamat lama
Route::redirect('/menu/the-dude-senior', '/the-dude'); // alamat lama
Route::redirect('/menu/incident-management', '/incident-management'); // alamat lama
Route::redirect('/menu/survey-report', '/survey-report'); // alamat lama
Route::redirect('/menu/installation-report', '/installation-report');
Route::redirect('/menu/troubleshoot-report', '/troubleshoot-report');
Route::redirect('/menu/preventive-maintenance', '/preventive-maintenance');
Route::redirect('/menu/data-pelanggan', '/customer-data'); // alamat lama
Route::redirect('/menu/data-teknis', '/technical-data'); // alamat lama
Route::redirect('/menu/modul-pembelajaran', '/learning-modules');
Route::redirect('/menu/device-delivery', '/device-delivery'); // alamat lama
Route::redirect('/menu/daily-report', '/daily-report'); // alamat lama
Route::redirect('/menu/monthly-report', '/monthly-report'); // alamat lama
Route::post('/bahasa', BahasaController::class)->name('bahasa');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    // Kabar dari js/keluar-otomatis.js bahwa pengguna masih aktif; dicatat oleh middleware-nya.
    Route::post('/aktivitas', fn () => response()->noContent())->middleware(KeluarOtomatis::class)->name('aktivitas');
    // Laporan js/halaman-terbuka.js. Jangan diawali /halaman: itu folder gambar rancangan yang ditutup server/apache.conf.
    Route::post('/tab/buka', [HalamanTerbukaController::class, 'buka'])->name('halaman.buka');
    Route::post('/tab/tutup', [HalamanTerbukaController::class, 'tutup'])->name('halaman.tutup');
});

// Setiap halaman di sini diperiksa lewat Hak Akses. Awali nama rute dengan 'route' menunya di config/menu.php.
Route::middleware(['auth', KeluarOtomatis::class, KeluarSaatDitutup::class, PeriksaAkses::class, JagaDataPortal::class])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfilController::class, 'edit'])->name('profil');
    Route::middleware('throttle:10,1,profil')->group(function () {
        Route::put('/profile/password', [ProfilController::class, 'password'])->name('profil.sandi');
        Route::delete('/profile', [ProfilController::class, 'destroy'])->name('profil.hapus');
    });

    // Tombol "Sinkronkan sekarang"; tidak punya menu, jadi hanya untuk Administrator.
    Route::post('/sinkron', function () {
        abort_unless(Sinkron::diatur(), 404);
        Sinkron::bangunkan(true);

        return back()->with('sukses', __('Sinkron sedang berjalan. Muat ulang halaman ini sebentar lagi.'));
    })->middleware('throttle:10,1,sinkron')->name('sinkron');

    Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna');
    Route::get('/pengguna/tambah', [PenggunaController::class, 'create'])->name('pengguna.tambah');
    Route::post('/pengguna', [PenggunaController::class, 'store'])->middleware('throttle:30,1,akun-baru')->name('pengguna.simpan');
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

    Route::view('/infrastructure/menu', 'kartu-anak')->name('kartu-infrastruktur'); // isinya dari config/menu.php
    Route::prefix('infrastructure')->controller(RakDcController::class)->group(function () {
        Route::get('/', 'index')->name('infrastruktur');
        Route::post('/dc', 'simpanDc')->name('infrastruktur.dc.buat');
        Route::put('/dc/{dc}', 'simpanDc')->whereNumber('dc')->name('infrastruktur.dc.ubah');
        Route::delete('/dc/{dc}', 'hapusDc')->whereNumber('dc')->name('infrastruktur.dc.hapus');
        Route::post('/rak', 'simpanRak')->name('infrastruktur.rak.buat');
        Route::put('/rak/{rak}', 'simpanRak')->whereNumber('rak')->name('infrastruktur.rak.ubah');
        Route::delete('/rak/{rak}', 'hapusRak')->whereNumber('rak')->name('infrastruktur.rak.hapus');
        Route::post('/perangkat', 'simpanPerangkat')->name('infrastruktur.perangkat.buat');
        Route::put('/perangkat/{perangkat}', 'simpanPerangkat')->whereNumber('perangkat')->name('infrastruktur.perangkat.ubah');
        Route::delete('/perangkat/{perangkat}', 'hapusPerangkat')->whereNumber('perangkat')->name('infrastruktur.perangkat.hapus');
    });

    Route::prefix('infrastructure/interkoneksi')->controller(InterkoneksiController::class)->group(function () {
        Route::get('/', 'index')->name('infrastruktur.interkoneksi');
        Route::post('/', 'simpan')->name('infrastruktur.interkoneksi.buat');
        Route::put('/{interkoneksi}', 'simpan')->whereNumber('interkoneksi')->name('infrastruktur.interkoneksi.ubah');
        Route::delete('/{interkoneksi}', 'hapus')->whereNumber('interkoneksi')->name('infrastruktur.interkoneksi.hapus');
        Route::get('/{interkoneksi}/dokumen', 'dokumen')->whereNumber('interkoneksi')->name('infrastruktur.interkoneksi.dokumen');
        Route::post('/dc', 'simpanDc')->name('infrastruktur.interkoneksi.dc.buat');
        Route::put('/dc/{lokasi}', 'simpanDc')->whereNumber('lokasi')->name('infrastruktur.interkoneksi.dc.ubah');
        Route::delete('/dc/{lokasi}', 'hapusDc')->whereNumber('lokasi')->name('infrastruktur.interkoneksi.dc.hapus');
    });

    Route::prefix('traffic-analytics')->controller(TrafikController::class)->group(function () {
        Route::get('/', 'index')->name('trafik');
        Route::get('/device/{device}', 'data')->whereNumber('device')->name('trafik.data');
        Route::post('/device/{device}/poll', 'poll')->whereNumber('device')->middleware('throttle:10,1,poll-trafik')->name('trafik.poll');
        Route::get('/nms', 'nms')->name('trafik.nms');
        Route::get('/nms/{device}', 'nmsData')->whereNumber('device')->name('trafik.nms.data');
        Route::get('/nms/{device}/detik', 'nmsDetik')->whereNumber('device')->name('trafik.nms.detik');
        Route::get('/screen', 'layar')->name('trafik.layar');
        Route::get('/screen/interface', 'layarInterface')->name('trafik.layar.interface');
        Route::get('/screen/data', 'layarData')->name('trafik.layar.data');
        Route::get('/screen/detik', 'layarDetik')->name('trafik.layar.detik');
        Route::get('/interface/{interface}/grafik', 'grafik')->whereNumber('interface')->name('trafik.grafik');
        Route::get('/interface/{interface}/detik', 'detik')->whereNumber('interface')->name('trafik.detik');
    });

    Route::prefix('traffic-analytics/alert')->controller(AlertController::class)->group(function () {
        Route::get('/', 'index')->name('trafik.alert');
        Route::get('/export', 'ekspor')->name('trafik.alert.ekspor');
        Route::get('/lonceng', 'lonceng')->name('trafik.alert.lonceng');
        Route::post('/dibaca', 'dibaca')->name('trafik.alert.dibaca');
        Route::post('/{alert}/acknowledge', 'akui')->whereNumber('alert')->name('trafik.alert.akui');
        Route::post('/{alert}/resolve', 'selesaikan')->whereNumber('alert')->name('trafik.alert.selesai');
        Route::post('/interface/{interface}', 'interface')->whereNumber('interface')->name('trafik.alert.interface');
    });

    Route::prefix('the-dude')->controller(DudeController::class)->group(function () {
        Route::get('/', 'index')->name('dude');
        Route::get('/data', 'data')->name('dude.data');
        Route::get('/toko', 'toko')->name('dude.toko');
        Route::get('/gangguan', 'gangguan')->name('dude.gangguan');
        Route::get('/riwayat/{layanan}/{rentang}', 'riwayat')->whereNumber('layanan')->whereAlpha('rentang')->name('dude.riwayat');
        Route::get('/ikon/{nama}', 'ikon')->where('nama', '[\w .-]+')->name('dude.ikon');
    });

    Route::prefix('device-access')->controller(AksesPerangkatController::class)->group(function () {
        Route::get('/', 'index')->name('akses-perangkat');
        Route::post('/simpan', 'simpan')->name('akses-perangkat.simpan');
        Route::post('/hapus', 'hapus')->name('akses-perangkat.hapus');
        Route::post('/kolom', 'simpanKolom')->name('akses-perangkat.kolom');
        Route::post('/kolom/hapus', 'hapusKolom')->name('akses-perangkat.kolom.hapus');
        Route::post('/password', 'password')->middleware('throttle:30,1,akses-password')->name('akses-perangkat.password');
    });

    Route::prefix('to-do-list')->controller(PapanTugasController::class)->group(function () {
        Route::get('/', 'index')->name('papan-tugas');
        Route::get('/data', 'data')->name('papan-tugas.data');
        Route::post('/aksi', 'aksi')->name('papan-tugas.aksi');
        Route::post('/lampiran/{tugas}', 'unggah')->whereNumber('tugas')->middleware('throttle:30,1,papan-lampiran')->name('papan-tugas.unggah');
        Route::get('/lampiran/{lampiran}', 'unduh')->whereNumber('lampiran')->name('papan-tugas.lampiran');
    });

    // Prosedur Operasional Standar dan Modul Pembelajaran: alamat dan cara kerjanya sama
    foreach ([['standard-operating-procedures', SopController::class, 'sop'], ['learning-modules', ModulController::class, 'modul']] as [$alamat, $pengendali, $n]) {
        Route::prefix($alamat)->controller($pengendali)->group(function () use ($n) {
            Route::get('/', 'index')->name($n);
            Route::get('/buku', 'buku')->name($n.'.buku');
            Route::get('/tambah', 'form')->name($n.'.tambah');
            Route::post('/', 'simpan')->name($n.'.buat');
            Route::prefix('{sop}')->where(['sop' => '[0-9]{1,9}', 'langkah' => '[0-9]{1,9}'])->group(function () use ($n) {
                Route::get('/', 'lihat')->name($n.'.lihat');
                Route::get('/ubah', 'form')->name($n.'.edit');
                Route::put('/', 'simpan')->name($n.'.ubah');
                Route::delete('/', 'hapus')->name($n.'.hapus');
                Route::post('/langkah', 'tambahLangkah')->name($n.'.langkah');
                Route::post('/urut', 'urut')->name($n.'.urut');
                Route::get('/langkah/{langkah}/gambar', 'gambar')->name($n.'.gambar');
                Route::post('/langkah/{langkah}/gambar', 'unggah')->middleware("throttle:200,1,$n-gambar")->name($n.'.unggah');
            });
        });
    }

    Route::prefix('incident-management')->controller(InsidenController::class)->group(function () {
        Route::get('/', 'index')->name('insiden');
        Route::get('/tambah', 'form')->name('insiden.tambah');
        Route::post('/', 'simpan')->name('insiden.buat');
        Route::prefix('{laporan}')->whereNumber('laporan')->group(function () {
            Route::get('/', 'lihat')->name('insiden.lihat');
            Route::get('/ubah', 'form')->name('insiden.edit');
            Route::put('/', 'simpan')->name('insiden.ubah');
            Route::delete('/', 'hapus')->name('insiden.hapus');
            Route::get('/pdf', 'pdf')->name('insiden.pdf');
        });
    });

    Route::prefix('device-delivery')->controller(PengirimanController::class)->group(function () {
        Route::get('/', 'index')->name('pengiriman');
        Route::get('/tambah', 'form')->name('pengiriman.tambah');
        Route::post('/', 'simpan')->name('pengiriman.buat');
        Route::prefix('{pengiriman}')->whereNumber('pengiriman')->group(function () {
            Route::get('/ubah', 'form')->name('pengiriman.edit');
            Route::get('/bukti/{jenis}', 'bukti')->whereIn('jenis', ['foto', 'tanda_terima'])->name('pengiriman.bukti');
            Route::put('/', 'simpan')->name('pengiriman.ubah');
            Route::delete('/', 'hapus')->name('pengiriman.hapus');
        });
    });

    Route::prefix('maintenance-schedule')->controller(PemeliharaanController::class)->group(function () {
        Route::get('/', 'index')->name('pemeliharaan');
        Route::get('/tambah', 'form')->name('pemeliharaan.tambah');
        Route::post('/', 'simpan')->name('pemeliharaan.buat');
        Route::prefix('{jadwal}')->whereNumber('jadwal')->group(function () {
            Route::get('/ubah', 'form')->name('pemeliharaan.edit');
            Route::put('/', 'simpan')->name('pemeliharaan.ubah');
            Route::delete('/', 'hapus')->name('pemeliharaan.hapus');
        });
    });

    Route::prefix('netmon')->controller(NetMonController::class)->group(function () {
        Route::get('/', 'index')->name('netmon');
        Route::post('/', 'simpan')->name('netmon.buat');
        Route::put('/{data}', 'simpan')->whereNumber('data')->name('netmon.ubah');
        Route::delete('/{data}', 'hapus')->whereNumber('data')->name('netmon.hapus');
    });

    Route::prefix('ip-address')->controller(IpAddressController::class)->group(function () {
        Route::get('/', 'index')->name('ip-address');
        foreach (['judul' => 'Judul', 'sub' => 'Sub', 'subnet' => 'Subnet', 'host' => 'Host'] as $jenis => $nama) {
            Route::post("/{$jenis}", "simpan{$nama}")->name("ip-address.{$jenis}.buat");
            Route::put("/{$jenis}/{{$jenis}}", "simpan{$nama}")->whereNumber($jenis)->name("ip-address.{$jenis}.ubah");
            Route::delete("/{$jenis}/{{$jenis}}", "hapus{$nama}")->whereNumber($jenis)->name("ip-address.{$jenis}.hapus");
        }
        Route::post('/impor', 'impor')->name('ip-address.impor');
    });

    Route::prefix('vlan')->controller(VlanController::class)->group(function () {
        Route::get('/', 'index')->name('vlan');
        Route::post('/', 'simpan')->name('vlan.buat');
        Route::put('/{vlan}', 'simpan')->whereNumber('vlan')->name('vlan.ubah');
        Route::delete('/{vlan}', 'hapus')->whereNumber('vlan')->name('vlan.hapus');
    });

    Route::prefix('ftp-client')->controller(FtpController::class)->group(function () {
        Route::get('/', 'index')->name('ftp-client');
        Route::post('/sambung', 'sambung')->name('ftp-client.sambung');
        Route::post('/putus', 'putus')->name('ftp-client.putus');
        Route::get('/isi', 'isi')->name('ftp-client.isi');
        Route::post('/folder', 'buatFolder')->name('ftp-client.folder');
        Route::post('/nama', 'gantiNama')->name('ftp-client.nama');
        Route::post('/hapus', 'hapus')->name('ftp-client.hapus');
        Route::get('/unduh', 'unduh')->name('ftp-client.unduh');
        Route::post('/unggah', 'unggah')->name('ftp-client.unggah');
        Route::delete('/akun/{akun}', 'hapusAkun')->whereNumber('akun')->name('ftp-client.akun.hapus');
    });

    Route::prefix('vendor-data')->controller(VendorController::class)->group(function () {
        Route::get('/', 'index')->name('vendor');
        Route::get('/tambah', 'form')->name('vendor.tambah');
        Route::post('/', 'simpan')->name('vendor.buat');
        Route::prefix('{data}')->whereNumber('data')->group(function () {
            Route::get('/ubah', 'form')->name('vendor.edit');
            Route::put('/', 'simpan')->name('vendor.ubah');
            Route::delete('/', 'hapus')->name('vendor.hapus');
        });
    });

    Route::prefix('daily-report')->controller(DailyReportController::class)->group(function () {
        Route::get('/', 'index')->name('daily-report');
        Route::get('/tambah', 'form')->name('daily-report.tambah');
        Route::post('/', 'simpan')->name('daily-report.buat');
        Route::prefix('{laporan}')->whereNumber('laporan')->group(function () {
            Route::get('/', 'lihat')->name('daily-report.lihat');
            Route::get('/ubah', 'form')->name('daily-report.edit');
            Route::get('/excel', 'excel')->name('daily-report.excel');
            Route::get('/gambar/{berkas}', 'gambar')->where('berkas', '[a-z0-9]+\.(png|jpg)')->name('daily-report.gambar');
            Route::put('/', 'simpan')->name('daily-report.ubah');
            Route::delete('/', 'hapus')->name('daily-report.hapus');
        });
    });

    Route::get('/monthly-report/analitik', [MonthlyReportController::class, 'analitik'])->name('monthly-report.analitik');
    // Alamat => [awalan nama rute, controller]; Monthly Report memakai halaman yang sama dengan Downtime Corporate.
    foreach ([
        'downtime-all-customer/retail' => ['downtime-retail', DowntimeController::class],
        'downtime-all-customer/corporate' => ['downtime-corporate', DowntimeCorporateController::class],
        'monthly-report' => ['monthly-report', MonthlyReportController::class],
    ] as $alamat => [$rute, $controller]) {
        Route::prefix($alamat)->controller($controller)->group(function () use ($rute) {
            Route::get('/', 'index')->name($rute);
            Route::get('/tambah', 'form')->name("{$rute}.tambah");
            Route::post('/', 'simpan')->name("{$rute}.buat");
            Route::prefix('{id}')->whereNumber('id')->group(function () use ($rute) {
                Route::get('/ubah', 'form')->name("{$rute}.edit");
                Route::put('/', 'simpan')->name("{$rute}.ubah");
                Route::delete('/', 'hapus')->name("{$rute}.hapus");
            });
        });
    }

    // Technical Support Report: alamat => [controller, nama rute]
    foreach ([
        'survey-report' => [SurveyReportController::class, 'survei'],
        'installation-report' => [InstallationReportController::class, 'instalasi'],
        'troubleshoot-report' => [TroubleshootReportController::class, 'troubleshoot'],
        'preventive-maintenance' => [PreventiveMaintenanceController::class, 'preventif'],
    ] as $alamat => [$controller, $rute]) {
        Route::prefix($alamat)->controller($controller)->group(function () use ($rute) {
            Route::get('/', 'index')->name($rute);
            Route::get('/tambah', 'form')->name("{$rute}.tambah");
            Route::post('/', 'simpan')->name("{$rute}.buat");
            Route::prefix('{id}')->where(['id' => '[0-9]{1,9}'])->group(function () use ($rute) {
                Route::get('/', 'lihat')->name("{$rute}.lihat");
                Route::get('/ubah', 'form')->name("{$rute}.edit");
                Route::put('/', 'simpan')->name("{$rute}.ubah");
                Route::delete('/', 'hapus')->name("{$rute}.hapus");
                Route::get('/pdf', 'pdf')->name("{$rute}.pdf");
                Route::get('/foto/{nama}', 'foto')->where('nama', '[\w.-]+')->name("{$rute}.foto");
            });
        });
    }

    // Wiki JWI: isinya disalin otomatis dari wiki.jwi.id (App\Services\Wiki\WikiSinkron). Sampah, audit, pengaturan, dan sinkron khusus Administrator.
    Route::prefix('wiki')->name('wiki')->controller(WikiController::class)->where(['id' => '[0-9]{1,9}'])->group(function () {
        Route::get('/', 'index');
        Route::get('/{tipe}', 'daftar')->whereIn('tipe', ['rak', 'buku'])->name('.daftar');
        Route::get('/rak/{id}', 'rak')->name('.rak');
        Route::get('/buku/{id}', 'buku')->name('.buku');
        Route::get('/bab/{id}', 'bab')->name('.bab');
        Route::get('/halaman/{id}', 'halaman')->name('.halaman');
        Route::get('/favorit', 'favoritSaya')->name('.favoritSaya');
        Route::post('/favorit/{id}', 'favorit')->name('.favorit');
        Route::get('/terbaru', 'terbaru')->name('.terbaru');
        Route::get('/tag', 'daftarTag')->name('.daftarTag');
        Route::get('/tautan/{id}', 'tautan')->name('.tautan');
        Route::get('/tambah/{tipe}', 'tambah')->whereIn('tipe', ['rak', 'buku', 'bab'])->name('.tambah');
        Route::get('/ubah/{id}', 'ubah')->name('.ubah');
        Route::post('/simpan', 'simpan')->name('.simpan');
        Route::get('/tulis', 'tulis')->name('.tulis');
        Route::post('/simpanHalaman', 'simpanHalaman')->name('.simpanHalaman');
        Route::post('/draft', 'draft')->name('.draft');
        Route::post('/draft/hapus', 'hapusDraft')->name('.hapusDraft');
        Route::post('/konversi', 'konversi')->name('.konversi');
        Route::get('/template/{id}', 'isiTemplate')->name('.isiTemplate');
        Route::get('/gambar', 'galeri')->name('.galeri');
        Route::get('/gambar/{id}', 'gambar')->name('.gambar');
        Route::post('/gambar/unggah', 'unggahGambar')->name('.unggahGambar');
        Route::post('/gambar/hapus/{id}', 'hapusGambar')->name('.hapusGambar');
        Route::get('/lampiran/{id}', 'lampiran')->name('.lampiran');
        Route::get('/salin/{id}', 'formSalin')->name('.formSalin');
        Route::post('/salin/{id}', 'salin')->name('.salin');
        Route::get('/pindah/{id}', 'formPindah')->name('.formPindah');
        Route::post('/pindah/{id}', 'pindah')->name('.pindah');
        Route::get('/urut/{id}', 'formUrut')->name('.formUrut');
        Route::post('/urut/{id}', 'urut')->name('.urut');
        Route::post('/ubahjadi/{id}', 'ubahJadi')->name('.ubahJadi');
        Route::get('/izin/{id}', 'formIzin')->name('.formIzin');
        Route::post('/izin/{id}', 'izin')->name('.izin');
        Route::get('/revisi/{id}', 'revisi')->name('.revisi');
        Route::get('/revisi/lihat/{id}', 'lihatRevisi')->name('.lihatRevisi');
        Route::get('/revisi/banding/{id}', 'bandingRevisi')->name('.bandingRevisi');
        Route::post('/revisi/pulihkan/{id}', 'pulihkanRevisi')->name('.pulihkanRevisi');
        Route::post('/revisi/hapus/{id}', 'hapusRevisi')->name('.hapusRevisi');
        Route::post('/komentar', 'komentar')->name('.komentar');
        Route::post('/komentar/ubah/{id}', 'ubahKomentar')->name('.ubahKomentar');
        Route::post('/komentar/hapus/{id}', 'hapusKomentar')->name('.hapusKomentar');
        Route::post('/komentar/arsip/{id}', 'arsipKomentar')->name('.arsipKomentar');
        Route::post('/pantau/{id}', 'pantau')->name('.pantau');
        Route::get('/notifikasi', 'notifikasi')->name('.notifikasi');
        Route::post('/hapus/{id}', 'hapus')->name('.hapus');
        Route::get('/ekspor/{id}/{format}', 'ekspor')->whereIn('format', ['html', 'pdf', 'txt', 'md', 'zip'])->name('.ekspor');
        Route::get('/impor', 'formImpor')->name('.formImpor');
        Route::post('/impor', 'impor')->name('.impor');
        Route::get('/cari', 'cari')->name('.cari');
        Route::get('/cari/cepat', 'cariCepat')->name('.cariCepat');
        Route::get('/sampah', 'sampah')->name('.sampah');
        Route::post('/sampah/pulihkan/{id}', 'pulihkanSampah')->name('.pulihkanSampah');
        Route::post('/sampah/hapus/{id}', 'hapusSampah')->name('.hapusSampah');
        Route::post('/sampah/kosongkan', 'kosongkanSampah')->name('.kosongkanSampah');
        Route::get('/audit', 'audit')->name('.audit');
        Route::get('/pengaturan', 'pengaturan')->name('.pengaturan');
        Route::post('/pengaturan', 'simpanPengaturan')->name('.simpanPengaturan');
        Route::post('/sinkron', 'sinkron')->name('.sinkron');
        Route::post('/sinkron/otomatis', 'sinkronOtomatis')->name('.sinkronOtomatis');
        Route::post('/sinkron/sumber/{id}', 'pakaiSumber')->name('.pakaiSumber');
    });

    // Link GDOC: Judul > Sub Judul > Link. Data dari dev.jwi.id hanya bisa dilihat, yang dibuat di sini bebas diubah.
    Route::prefix('link-gdoc')->name('link-gdoc')->controller(LinkGdocController::class)->where(['id' => '[0-9]{1,9}'])->group(function () {
        Route::get('/', 'index');
        Route::post('/sinkron', 'sinkron')->middleware('throttle:10,1,sinkron')->name('.sinkron');
        foreach (['judul', 'subjudul', 'link'] as $jenis) {
            $nama = ucfirst($jenis);
            Route::post("/{$jenis}/save", "simpan{$nama}")->name(".{$jenis}.simpan");
            Route::post("/{$jenis}/update", "ubah{$nama}")->name(".{$jenis}.ubah");
            Route::post("/{$jenis}/delete/{id}", "hapus{$nama}")->name(".{$jenis}.hapus");
        }
    });

    foreach (['alfamidi' => AlfamidiController::class, 'lawson' => LawsonController::class] as $toko => $controller) {
        Route::prefix($toko)->name($toko)->controller($controller)->whereNumber('id')->group(function () {
            Route::get('/', 'index');
            Route::get('/tambah/{bagian}', 'tambah')->whereIn('bagian', array_keys(DataToko::BAGIAN))->name('.tambah');
            Route::post('/', 'simpan')->name('.simpan');
            Route::post('/impor', 'impor')->name('.impor');
            Route::post('/ekspor', 'ekspor')->name('.ekspor');
            Route::get('/{id}/ubah', 'ubah')->name('.ubah');
            Route::get('/{id}/berkas/{kolom}', 'berkas')->name('.berkas');
            Route::put('/{id}', 'simpan')->name('.perbarui');
            Route::delete('/{id}', 'hapus')->name('.hapus');
        });
    }
    Route::prefix('data-ap')->name('data-ap')->controller(DataApController::class)->whereNumber('id')->group(function () {
        Route::get('/', 'index');
        Route::get('/tambah', 'tambah')->name('.tambah');
        Route::post('/', 'simpan')->name('.simpan');
        Route::post('/impor', 'impor')->name('.impor');
        Route::get('/{id}/ubah', 'ubah')->name('.ubah');
        Route::get('/{id}/berkas/{kolom}', 'berkas')->whereIn('kolom', ['foto_kondisi', 'foto_sn'])->name('.berkas');
        Route::patch('/{id}/whitelist', 'whitelist')->name('.whitelist');
        Route::put('/{id}', 'simpan')->name('.perbarui');
        Route::delete('/{id}', 'hapus')->name('.hapus');
    });
    Route::view('/store-data', 'kartu-anak')->name('kartu-toko');
    Route::view('/customer-data', 'kartu-anak')->name('kartu-pelanggan');
    Route::view('/downtime-all-customer', 'kartu-anak')->name('kartu-downtime');
    Route::view('/technical-support-report', 'kartu-anak')->name('kartu-laporan-teknis'); // isinya dari config/menu.php
    Route::view('/technical-data', 'data-teknis')->name('data-teknis'); // kartu menunya diatur di tampilannya

    Route::get('/menu/{slug}', SegeraHadirController::class)->name('segera-hadir');
});

// Supaya halaman "tidak ditemukan" ikut bahasa yang dipilih.
Route::fallback(fn () => abort(404))->middleware(KeluarSaatDitutup::class);
