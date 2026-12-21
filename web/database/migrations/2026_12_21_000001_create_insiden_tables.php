<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Manajemen Insiden: laporan (Incident Report) dan baris kronologinya. Waktu disimpan dalam UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insiden_laporan', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique()->comment('IR-dd/mm/yyyy-NNN');
            $t->string('pelanggan', 150)->comment('judul surat: Incident Report {pelanggan}');
            $t->string('perusahaan', 60)->index();
            $t->string('nama_head', 100)->comment('nama di atas "Head Of NOC"');
            $t->string('tanda_tangan')->nullable()->comment('berkas di storage/app/private');
            $t->enum('status', ['On Progress', 'Monitoring', 'Pending', 'Resolved'])->default('On Progress');
            $t->timestamps();
        });

        Schema::create('insiden_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('laporan_id')->constrained('insiden_laporan')->cascadeOnDelete();
            $t->unsignedSmallInteger('urutan');
            $t->dateTime('waktu');
            $t->text('informasi');
            $t->index(['laporan_id', 'urutan']);
        });
    }

    public function down(): void
    {
        foreach (['baris', 'laporan'] as $t) {
            Schema::dropIfExists("insiden_{$t}");
        }
    }
};
