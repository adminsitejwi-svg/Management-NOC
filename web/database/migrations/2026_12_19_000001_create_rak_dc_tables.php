<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Rak DC: data center -> rak -> perangkat. Nama tabel dan kolom sama dengan portal dev.jwi.id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_data_center_dc', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kode_dc', 50)->unique();
            $t->string('nama_dc', 150);
            $t->text('alamat')->nullable();
            $t->string('gedung', 100)->nullable();
            $t->string('lantai', 50)->nullable();
            $t->string('pic', 150)->nullable();
            $t->string('kontak', 30)->nullable();
            $t->boolean('status')->default(true);
            $t->text('keterangan')->nullable();
            $t->timestamps();
        });

        Schema::create('md_data_rak', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('data_center_id');
            $t->string('kode_rak', 50);
            $t->string('nama_rak', 100);
            $t->decimal('ukuran_u', 5, 2)->comment('tinggi rak dalam U');
            $t->decimal('tinggi_cm', 8, 2)->nullable();
            $t->decimal('lebar_cm', 8, 2)->nullable();
            $t->decimal('kedalaman_cm', 8, 2)->nullable();
            $t->string('lokasi_rak', 150)->nullable();
            $t->string('kapasitas_listrik', 50)->nullable();
            $t->boolean('status')->default(true);
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->unique(['data_center_id', 'kode_rak']);
            $t->foreign('data_center_id')->references('id')->on('md_data_center_dc')->restrictOnDelete();
        });

        Schema::create('md_data_perangkat', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('data_rak_id');
            $t->string('kode_perangkat', 50)->unique();
            $t->string('nama_perangkat', 150);
            $t->string('jenis_perangkat', 100);
            $t->string('merk', 100)->nullable();
            $t->string('model', 100)->nullable();
            $t->string('serial_number', 150)->nullable();
            $t->decimal('ukuran_u', 5, 2);
            $t->decimal('posisi_u', 5, 2)->nullable()->comment('U paling bawah yang ditempati; null = belum ditempatkan');
            $t->string('ip_address', 45)->nullable();
            $t->string('mac_address', 50)->nullable();
            $t->date('tanggal_pasang')->nullable();
            $t->boolean('status')->default(true);
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->foreign('data_rak_id')->references('id')->on('md_data_rak')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('md_data_perangkat');
        Schema::dropIfExists('md_data_rak');
        Schema::dropIfExists('md_data_center_dc');
    }
};
