<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Downtime All Customer: satu baris = satu gangguan pelanggan. Waktunya WIB, durasinya dalam menit (dihitung aplikasi). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_downtime_pelanggan', function (Blueprint $table) {
            $table->id();
            $table->string('segmen', 20); // retail | corporate
            $table->string('client', 150);
            $table->dateTime('start_time');
            $table->dateTime('finish_time');
            $table->unsignedInteger('durasi_menit');
            $table->string('jenis_layanan', 100);
            $table->text('problem');
            $table->text('action');
            $table->text('note')->nullable();
            $table->string('solver', 150);
            $table->dateTime('backup_start')->nullable();
            $table->dateTime('backup_finish')->nullable();
            $table->unsignedInteger('backup_durasi_menit')->nullable();
            $table->timestamps();
            $table->index(['segmen', 'start_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_downtime_pelanggan');
    }
};
