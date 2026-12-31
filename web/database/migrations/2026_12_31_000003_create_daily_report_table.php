<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Daily Report: laporan kegiatan harian satu karyawan, strukturnya sama dengan "Daily Report Fahri 09 Maret 2026.xlsx". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_daily_report', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index()->comment('Akun pembuatnya, untuk mengisi otomatis laporan berikutnya');
            $t->string('nama', 150)->comment('Employee Name');
            $t->string('departemen', 150)->comment('Department / Team');
            $t->string('jabatan', 150)->comment('Position / Role');
            $t->string('manager', 150)->comment('Manager');
            $t->date('tanggal')->index()->comment('Date');
            $t->string('shift_mulai', 5)->comment('Shift Start, HH:MM');
            $t->string('shift_selesai', 5)->comment('Shift End, HH:MM; lebih awal dari mulai = lewat tengah malam');
            $t->string('lokasi', 200)->comment('Location / Site / Job No.');
            $t->string('kontak', 255)->comment('Contact (Phone / Email)');
            $t->json('kegiatan')->comment('[{kegiatan, mulai, selesai, catatan}]');
            $t->text('ringkasan')->nullable()->comment('End-of-Day Summary');
            $t->string('tanda_tangan')->nullable()->comment('Employee Signature, letaknya di storage/app/private');
            $t->json('lampiran')->comment('Sheet Lampiran: [{keterangan, gambar}]');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_daily_report');
    }
};
