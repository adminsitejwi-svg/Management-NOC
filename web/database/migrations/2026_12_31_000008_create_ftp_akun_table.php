<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Teknis > FTP Client: akun tersimpan. Nama tabel dan kolomnya sama dengan FTP Client di portal dev.jwi.id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_ftp_akun', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nama', 100)->unique('uniq_nama');
            $table->string('protokol', 10)->default('ftp'); // ftp | ftps | sftp
            $table->string('host');
            $table->unsignedInteger('port')->default(21);
            $table->string('username', 150);
            $table->text('password')->nullable(); // terenkripsi dengan APP_KEY
            $table->string('folder_awal')->nullable();
            $table->boolean('pasif')->default(true);
            $table->string('dibuat_oleh', 100)->nullable();
            $table->dateTime('created_at')->nullable()->useCurrent();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_ftp_akun');
    }
};
