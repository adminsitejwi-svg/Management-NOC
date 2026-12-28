<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Survey Report; nama tabel dan kolomnya sama dengan portal dev.jwi.id. created_at disimpan dalam UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_survey_report', function (Blueprint $t) {
            $t->increments('id');
            $t->string('survey_id', 30)->unique()->comment('SVR-dd/mm/yyyy-NNN');
            $t->string('perusahaan', 100);
            $t->string('nama_pelanggan', 200)->comment('Nama Calon Pelanggan');
            $t->string('tipe_bisnis', 100);
            $t->text('alamat');
            $t->string('telepon', 50)->nullable();
            $t->string('email_pelanggan')->nullable();
            $t->date('tgl_spk')->nullable();
            $t->string('no_spk', 100)->nullable();
            $t->date('tanggal_pelaksanaan')->index();
            $t->string('jenis_layanan', 100)->comment('Jenis Survey');
            $t->string('layanan', 200);
            $t->text('catatan')->nullable()->comment('satu poin per baris');
            $t->mediumText('rekomendasi')->nullable()->comment('JSON [[sisi internal/teknisi, sisi klien], ...]');
            $t->text('resume')->nullable()->comment('isi 3. Resume/Rekomendasi');
            $t->string('pelaksana')->nullable()->comment('Dilaksanakan Oleh');
            $t->text('lampiran')->nullable()->comment('JSON [{file, ket}, ...]; berkasnya di storage/app/private/survei');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_survey_report');
    }
};
