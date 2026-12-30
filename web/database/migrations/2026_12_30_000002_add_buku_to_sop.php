<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SOP disusun seperti buku: judul buku, lalu sub judul (bab). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('d_sop', function (Blueprint $t) {
            $t->string('buku', 150)->nullable()->after('user_id');
            $t->string('bab', 150)->nullable()->after('buku');
        });
    }

    public function down(): void
    {
        Schema::table('d_sop', fn (Blueprint $t) => $t->dropColumn(['buku', 'bab']));
    }
};
