<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NetMon ZTE: akun SSH, isi terakhir, dan riwayat redaman ONU tiap OLT. Nama tabel sama dengan portal dev.jwi.id. Waktunya WIB. */
return new class extends Migration
{
    public function up(): void
    {
        $milikDevice = fn (Blueprint $t) => $t->foreign('device_id')->references('id')->on('d_device_monitoring')->cascadeOnDelete();

        Schema::create('d_olt_ssh', function (Blueprint $t) use ($milikDevice) {
            $t->increments('id');
            $t->unsignedInteger('device_id')->unique();
            $t->string('ssh_host', 100)->nullable()->comment('kosong = IP device');
            $t->unsignedSmallInteger('ssh_port')->default(22);
            $t->string('ssh_user', 100);
            $t->text('ssh_password')->comment('terenkripsi');
            $t->string('host_key', 120)->comment('sidik kunci server; login dibatalkan bila berubah');
            $t->string('pon_default', 20)->nullable()->comment('PON yang terakhir dibuka');
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $milikDevice($t);
        });

        Schema::create('d_olt_onu', function (Blueprint $t) use ($milikDevice) {
            $t->increments('id');
            $t->unsignedInteger('device_id');
            $t->string('pon', 20);
            $t->string('onu', 30)->comment('pon:nomor, mis. 1/1/3:12');
            $t->decimal('rx', 7, 3)->nullable()->comment('dBm; kosong = N/A');
            $t->string('rx_teks', 30)->nullable();
            $t->dateTime('rx_at')->nullable();
            $t->string('nama')->nullable()->comment('Name di OLT: nama / nomor pelanggan');
            $t->string('sn', 64)->nullable();
            $t->dateTime('nama_at')->nullable();
            $t->unique(['device_id', 'onu']);
            $t->index(['device_id', 'pon']);
            $milikDevice($t);
        });

        // Barisnya jutaan: tanpa foreign key supaya menghapus device tetap cepat, sisanya dibersihkan Olt::bersihkan().
        Schema::create('d_olt_onu_rx_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('device_id');
            $t->string('onu', 30);
            $t->decimal('rx', 7, 3)->nullable();
            $t->dateTime('created_at')->index();
            $t->index(['device_id', 'onu', 'created_at']);
        });

        Schema::create('d_olt_sync', function (Blueprint $t) use ($milikDevice) {
            $t->unsignedInteger('device_id')->primary();
            $t->dateTime('mulai')->nullable();
            $t->dateTime('selesai')->nullable();
            $t->boolean('ok')->default(false);
            $t->string('pesan', 500)->nullable();
            $t->unsignedInteger('jumlah_pon')->default(0);
            $t->unsignedInteger('jumlah_onu')->default(0);
            $t->unsignedInteger('nama_dibaca')->default(0);
            $t->decimal('durasi_detik', 8, 1)->nullable();
            $milikDevice($t);
        });
    }

    public function down(): void
    {
        foreach (['d_olt_sync', 'd_olt_onu_rx_log', 'd_olt_onu', 'd_olt_ssh'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
