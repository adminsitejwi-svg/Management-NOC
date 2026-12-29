<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** To-Do List: papan tugas per akun, mengikuti tasksboard.com. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_papan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('nama', 100);
            $t->string('latar', 20)->nullable();
            $t->boolean('utama')->default(false)->comment('Papan utama: tidak bisa dihapus');
            $t->timestamps();
        });
        Schema::create('d_papan_daftar', function (Blueprint $t) {
            $t->id();
            $t->foreignId('papan_id')->constrained('d_papan')->cascadeOnDelete();
            $t->string('nama', 100);
            $t->string('warna', 20)->nullable();
            $t->string('sortir', 20)->default('manual');
            $t->boolean('utama')->default(false)->comment('Daftar bawaan: tidak bisa dihapus');
            $t->integer('urutan')->default(0);
            $t->timestamps();
        });
        Schema::create('d_papan_tugas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('daftar_id')->constrained('d_papan_daftar')->cascadeOnDelete();
            $t->foreignId('induk_id')->nullable()->constrained('d_papan_tugas')->cascadeOnDelete();
            $t->string('judul', 500);
            $t->text('detail')->nullable();
            $t->date('tanggal')->nullable()->index();
            $t->string('jam', 5)->nullable();
            $t->date('tenggat')->nullable();
            $t->string('ulangi', 10)->nullable();
            $t->unsignedTinyInteger('prioritas')->default(0)->comment('0 = tanpa, 1 = rendah, 2 = sedang, 3 = tinggi');
            $t->json('label')->nullable();
            $t->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $t->integer('urutan')->default(0);
            $t->timestamp('selesai_pada')->nullable();
            $t->timestamps();
            $t->softDeletes('dihapus_pada');
        });
        Schema::create('d_papan_lampiran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tugas_id')->constrained('d_papan_tugas')->cascadeOnDelete();
            $t->string('nama');
            $t->string('berkas');
            $t->unsignedInteger('ukuran');
            $t->timestamps();
        });
        Schema::create('d_papan_riwayat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('papan_id')->constrained('d_papan')->cascadeOnDelete();
            $t->foreignId('tugas_id')->nullable()->constrained('d_papan_tugas')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kegiatan', 60);
            $t->string('rincian', 500)->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['riwayat', 'lampiran', 'tugas', 'daftar'] as $t) {
            Schema::dropIfExists("d_papan_{$t}");
        }
        Schema::dropIfExists('d_papan');
    }
};
