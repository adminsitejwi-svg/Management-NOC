<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Keterangan pengiriman, teks bebas dan boleh kosong. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('d_pengiriman_perangkat', fn (Blueprint $t) => $t->text('keterangan')->nullable()->after('status'));
    }

    public function down(): void
    {
        Schema::table('d_pengiriman_perangkat', fn (Blueprint $t) => $t->dropColumn('keterangan'));
    }
};
