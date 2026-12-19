<?php

use App\Services\Sinkron;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Catatan sinkron dari dev.jwi.id. Nomor id data yang dibuat di sini dimulai dari Sinkron::BATAS, supaya tidak pernah bertabrakan dengan id dari portal. */
return new class extends Migration
{
    private const TABEL = ['md_data_center_dc', 'md_data_rak', 'md_data_perangkat', 'md_device_judul', 'd_device_monitoring', 'd_device_interface', 'd_topologi'];

    public function up(): void
    {
        Schema::create('sinkron', function (Blueprint $t) {
            $t->string('kunci', 60)->primary();
            $t->mediumText('nilai')->nullable();
        });

        foreach (self::TABEL as $tabel) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `{$tabel}` AUTO_INCREMENT = ".Sinkron::BATAS);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkron');
    }
};
