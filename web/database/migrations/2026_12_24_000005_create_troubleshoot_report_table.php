<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Troubleshoot Report; nama tabel dan kolomnya sama dengan portal dev.jwi.id. created_at disimpan dalam UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_troubleshoot_report', function (Blueprint $t) {
            $t->increments('id');
            $t->string('trouble_id', 30)->unique()->comment('TRB-dd/mm/yyyy-NNN');
            $t->string('perusahaan', 100);
            $t->string('nama_pelanggan', 200);
            $t->string('tipe_bisnis', 100);
            $t->text('alamat');
            $t->string('telepon', 50)->nullable();
            $t->string('email_pelanggan')->nullable();
            $t->date('tgl_spk')->nullable();
            $t->string('no_spk', 100)->nullable();
            $t->date('tanggal_pelaksanaan')->index();
            $t->string('pelaksana');
            $t->string('jenis_layanan', 100);
            $t->text('catatan')->nullable();
            $t->text('trouble')->comment('3. Deskripsi Pekerjaan - Trouble');
            $t->text('action')->comment('3. Deskripsi Pekerjaan - Action');
            $t->text('resume')->nullable()->comment('4. Resume, satu poin per baris');
            $t->string('dibuat_oleh', 150)->nullable()->comment('Teknis');
            $t->string('diketahui_oleh', 150)->nullable()->comment('Branch Manager/Spv/Mng');
            $t->text('lampiran')->nullable()->comment('JSON [{file, ket}, ...]; berkasnya di storage/app/private/troubleshoot');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_troubleshoot_report');
    }
};
