<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jadwal Pemeliharaan (Maintenance Schedule). Tanggal dan jam disimpan apa adanya dalam WIB. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_maintenance', function (Blueprint $t) {
            $t->id()->comment('ID pemeliharaan');
            $t->string('maintenance_name', 150)->comment('Nama kegiatan');
            $t->enum('maintenance_type', ['Preventive Maintenance', 'Corrective Maintenance', 'Inspection', 'Upgrade Maintenance', 'Emergency Maintenance'])->comment('Jenis pemeliharaan');
            $t->enum('device_name', ['Router', 'Switch', 'OLT', 'ONT', 'Firewall', 'Access Point', 'Server', 'UPS', 'Radio Wireless'])->comment('Nama perangkat jaringan');
            $t->string('location', 150)->comment('Lokasi perangkat');
            $t->text('description')->comment('Deskripsi pekerjaan');
            $t->date('scheduled_date')->index()->comment('Tanggal pemeliharaan');
            $t->time('start_time')->comment('Jam mulai');
            $t->time('end_time')->comment('Jam selesai; lebih awal dari jam mulai = selesai hari berikutnya');
            $t->string('technician', 100)->comment('Teknisi pelaksana');
            $t->enum('status', ['Scheduled', 'In Progress', 'Completed', 'Delayed', 'Cancelled'])->default('Scheduled')->index()->comment('Status pemeliharaan');
            $t->text('notes')->nullable()->comment('Catatan');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_maintenance');
    }
};
