<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Teknis > Data VLAN. Nama tabel dan kolomnya sama dengan Data VLAN di portal dev.jwi.id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_vlan', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('vlan_id'); // 1 - 4094
            $table->string('nama_vlan', 150);
            $table->string('jenis_layanan', 100);
            $table->string('lokasi_pop', 150);
            $table->string('status', 20)->default('Aktif');
            $table->text('keterangan')->nullable();
            $table->dateTime('created_at')->nullable()->useCurrent();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['vlan_id', 'lokasi_pop'], 'uniq_vlan_lokasi');
        });
        Schema::create('md_vlan_perangkat', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('md_vlan_id')->index('idx_md_vlan_id');
            $table->string('nama_perangkat', 150);
            $table->string('vendor', 100)->nullable();
            $table->string('interface_port', 150)->nullable();
            $table->string('mode_port', 50)->nullable();
            $table->text('keterangan')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->foreign('md_vlan_id', 'fk_vlan_perangkat_vlan')->references('id')->on('md_vlan')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('md_vlan_perangkat');
        Schema::dropIfExists('md_vlan');
    }
};
