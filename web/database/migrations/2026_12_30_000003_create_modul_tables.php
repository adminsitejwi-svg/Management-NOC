<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Modul Pembelajaran: judul di dalam modul, dan bab-babnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_modul', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('buku', 150)->nullable()->comment('nama modul');
            $t->string('judul', 200);
            $t->text('keterangan')->nullable();
            $t->timestamp('selesai_pada')->nullable()->comment('kosong = draft');
            $t->timestamps();
        });
        Schema::create('d_modul_bab', function (Blueprint $t) {
            $t->id();
            $t->foreignId('modul_id')->constrained('d_modul')->cascadeOnDelete();
            $t->string('judul', 200)->nullable();
            $t->mediumText('isi')->nullable();
            $t->string('gambar')->nullable();
            $t->unsignedInteger('urutan')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_modul_bab');
        Schema::dropIfExists('d_modul');
    }
};
