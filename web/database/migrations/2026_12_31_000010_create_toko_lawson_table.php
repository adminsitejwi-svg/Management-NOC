<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Toko > Lawson. Nama tabel dan kolomnya sama dengan Data Toko Lawson di portal dev.jwi.id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_toko_lawson', function (Blueprint $table) {
            $table->increments('id');
            $table->enum('kategori', ['fo', 'modem', 'vsat'])->default('fo')->index('idx_toko_lawson_kategori');
            $table->string('nama_pengisi', 100);
            $table->string('perusahaan', 100)->index('idx_toko_lawson_perusahaan');
            $table->date('tanggal');
            $table->string('toko', 20)->default('Lawson');
            $table->string('branch', 100)->index('idx_toko_lawson_branch');
            $table->string('kode_toko', 50)->index('idx_toko_lawson_kode_toko');
            $table->string('nama_toko', 150);
            $table->string('foto_sn_fortigate')->nullable();
            $table->string('id_pelanggan_fo', 100)->nullable();
            $table->string('sn_ont_fo')->nullable();
            foreach ([1, 2] as $n) {
                $table->string("tipe_modem_gsm_{$n}", 100)->nullable();
                $table->string("foto_imei_modem_{$n}")->nullable();
                $table->string("msisdn_modem_{$n}", 150)->nullable();
                $table->string("iccid_modem_{$n}", 150)->nullable();
            }
            $table->text('sharelock_tikor_alamat');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('kategori_koneksi_vsat', 100)->nullable();
            $table->string('nama_vendor', 150)->nullable();
            $table->string('nomor_inet', 100)->nullable();
            $table->string('kategori_produk', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_toko_lawson');
    }
};
