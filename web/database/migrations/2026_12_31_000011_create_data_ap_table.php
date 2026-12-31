<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Toko > Data AP. Susunannya mengikuti Google Sheet "PENDATAAN PEMASANGAN AP LAWSON", kode dan nama toko dipisah. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_data_ap', function (Blueprint $table) {
            $table->increments('id');
            $table->date('tanggal');
            $table->string('nama_support', 100);
            $table->string('toko', 20);
            $table->string('kode_toko', 50)->index('idx_data_ap_kode_toko');
            $table->string('nama_toko', 150)->default('');
            $table->string('merk', 100);
            $table->string('sn_ap', 100);
            foreach (['kondisi', 'sn'] as $f) {
                $table->string("foto_{$f}")->nullable(); // unggahan
                $table->string("link_{$f}", 500)->nullable(); // Google Drive
            }
            $table->boolean('whitelist_edc')->default(false);
            $table->boolean('whitelist_pdt')->default(false);
            $table->string('ip', 45)->nullable();
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('status_remote', 50)->nullable();
            $table->string('keterangan', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_data_ap');
    }
};
