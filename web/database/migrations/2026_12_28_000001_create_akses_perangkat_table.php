<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Akses Perangkat: akun login router, cloud, dan switch. Susunannya sama dengan d_akses_perangkat di portal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_akses_perangkat', function (Blueprint $t) {
            $t->increments('id');
            $t->enum('jenis', ['router', 'cloud', 'switch'])->index('idx_akses_jenis');
            $t->string('ip')->nullable();
            $t->string('username', 150)->nullable();
            $t->text('password')->nullable()->comment('Terenkripsi memakai APP_KEY');
            $t->unsignedSmallInteger('port')->nullable()->comment('Switch: port SSH');
            $t->unsignedSmallInteger('port_telnet')->nullable()->comment('Hanya switch');
            $t->string('keterangan')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_akses_perangkat');
    }
};
