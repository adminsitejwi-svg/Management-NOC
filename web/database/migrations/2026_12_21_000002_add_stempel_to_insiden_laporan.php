<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insiden_laporan', function (Blueprint $t) {
            $t->boolean('stempel')->default(true)->after('tanda_tangan')->comment('logo perusahaan sebagai stempel di belakang tanda tangan');
        });
    }

    public function down(): void
    {
        Schema::table('insiden_laporan', fn (Blueprint $t) => $t->dropColumn('stempel'));
    }
};
