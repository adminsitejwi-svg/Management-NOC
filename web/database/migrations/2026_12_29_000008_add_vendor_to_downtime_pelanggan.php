<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vendor gangguan corporate; namanya dipilih dari Data Pelanggan (d_pelanggan.nama_vendor). Retail tidak memakainya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('d_downtime_pelanggan', function (Blueprint $table) {
            $table->string('vendor', 150)->nullable()->after('client');
        });
    }

    public function down(): void
    {
        Schema::table('d_downtime_pelanggan', function (Blueprint $table) {
            $table->dropColumn('vendor');
        });
    }
};
