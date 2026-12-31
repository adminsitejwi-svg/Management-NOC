<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Monthly Report: kolomnya sama dengan Downtime Corporate (d_downtime_pelanggan). Waktunya WIB, durasinya dalam menit (dihitung aplikasi). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_monthly_report', function (Blueprint $table) {
            $table->id();
            $table->string('client', 150);
            $table->string('vendor', 150);
            $table->dateTime('start_time')->index();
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
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_monthly_report');
    }
};
