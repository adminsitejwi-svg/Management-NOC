<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosts', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('alamat', 190);
            $table->unsignedSmallInteger('port');
            $table->boolean('aktif')->default(true);

            // Kolom di bawah ini diisi oleh layanan Rust (waktu dalam UTC).
            $table->string('status', 10)->default('belum');
            $table->double('latensi_ms')->nullable();
            $table->string('pesan', 190)->nullable();
            $table->dateTime('status_sejak')->nullable();
            $table->dateTime('dicek_pada')->nullable();

            $table->timestamps();
            $table->unique(['alamat', 'port']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosts');
    }
};
