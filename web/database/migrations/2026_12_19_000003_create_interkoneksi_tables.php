<?php

use App\Services\Sinkron;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data Center & Interkoneksi. Nama tabel dan kolom sama dengan portal dev.jwi.id; md_data_center berbeda dengan md_data_center_dc milik Data Rak DC.
 * Nomor id data yang dibuat di sini dimulai dari Sinkron::BATAS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_data_center', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nama_dc');
            $t->text('alamat_dc');
            $t->string('lokasi_rak');
            $t->dateTime('created_at')->nullable()->useCurrent();
        });

        Schema::create('d_interkoneksi', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kode_interkoneksi', 100)->unique();
            $t->string('customer');
            $t->unsignedInteger('data_center_id')->nullable()->index();
            $t->string('sumber');
            $t->string('tujuan');
            $t->string('label_kabel')->nullable();
            $t->string('status', 100)->nullable();
            $t->text('note')->nullable();
            $t->string('file_dokumen')->nullable()->comment('berkas di storage/app/private');
            $t->string('file_dokumen_asli')->nullable();
            $t->dateTime('created_at')->nullable()->useCurrent();
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (['md_data_center', 'd_interkoneksi'] as $tabel) {
                DB::statement("ALTER TABLE `{$tabel}` AUTO_INCREMENT = ".Sinkron::BATAS);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('d_interkoneksi');
        Schema::dropIfExists('md_data_center');
    }
};
