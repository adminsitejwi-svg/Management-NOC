<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prosedur Operasional Standar: dokumen SOP dan langkah-langkahnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_sop', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('judul', 200);
            $t->text('keterangan')->nullable();
            $t->timestamp('selesai_pada')->nullable()->comment('kosong = draft');
            $t->timestamps();
        });
        Schema::create('d_sop_langkah', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sop_id')->constrained('d_sop')->cascadeOnDelete();
            $t->string('judul', 200)->nullable();
            $t->text('isi')->nullable();
            $t->string('gambar')->nullable();
            $t->unsignedInteger('urutan')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_sop_langkah');
        Schema::dropIfExists('d_sop');
    }
};
