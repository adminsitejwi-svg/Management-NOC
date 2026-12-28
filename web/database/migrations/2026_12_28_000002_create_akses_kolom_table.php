<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kolom buatan pengguna di Akses Perangkat. Isinya di d_akses_perangkat.tambahan: {"k<id kolom>": "isi"}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_akses_kolom', function (Blueprint $t) {
            $t->increments('id');
            $t->enum('jenis', ['router', 'cloud', 'switch']);
            $t->string('nama', 50);
            $t->timestamps();
            $t->unique(['jenis', 'nama']);
        });
        Schema::table('d_akses_perangkat', function (Blueprint $t) {
            $t->text('tambahan')->nullable()->after('keterangan')->comment('JSON isi kolom buatan pengguna');
        });
    }

    public function down(): void
    {
        Schema::table('d_akses_perangkat', fn (Blueprint $t) => $t->dropColumn('tambahan'));
        Schema::dropIfExists('d_akses_kolom');
    }
};
