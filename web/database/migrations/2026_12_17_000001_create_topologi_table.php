<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Topologi jaringan (editor draw.io). Nama tabel dan kolom sama dengan portal dev.jwi.id, tetapi waktunya UTC seperti tabel Laravel lain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_topologi', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nama', 150);
            $t->text('keterangan')->nullable();
            $t->longText('xml')->nullable()->comment('isi diagram draw.io, untuk dibuka dan diubah lagi');
            $t->string('gambar')->nullable()->comment('PNG hasil simpan di storage/app/private');
            $t->string('created_by', 100)->nullable();
            $t->string('updated_by', 100)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_topologi');
    }
};
