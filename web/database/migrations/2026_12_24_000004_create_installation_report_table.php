<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Installation Report; nama tabel dan kolomnya sama dengan portal dev.jwi.id. created_at disimpan dalam UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_installation_report', function (Blueprint $t) {
            $t->increments('id');
            $t->string('install_id', 30)->unique()->comment('INS-dd/mm/yyyy-NNN');
            $t->string('perusahaan', 100);
            $t->string('nama_pelanggan', 200);
            $t->string('tipe_bisnis', 100);
            $t->text('alamat');
            $t->string('pic_hp', 150)->nullable()->comment('PIC/HP');
            $t->string('email_pelanggan')->nullable();
            $t->date('tgl_spk')->nullable();
            $t->string('no_spk', 100)->nullable();
            $t->date('tanggal_pelaksanaan')->index();
            $t->string('pelaksana');
            $t->string('jenis_layanan', 100);
            $t->string('layanan', 200);
            $t->text('catatan')->nullable();
            $t->string('nama_perangkat', 150)->nullable();
            $t->string('dibuat_oleh', 150)->nullable()->comment('Teknis');
            $t->string('diketahui_oleh', 150)->nullable();
            $t->text('lampiran')->nullable()->comment('JSON [{file, ket}, ...]; berkasnya di storage/app/private/instalasi');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_installation_report');
    }
};
