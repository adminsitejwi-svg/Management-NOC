<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Manajemen SLA. Data yang masih dipakai tabel lain tidak bisa dihapus. Waktu disimpan dalam UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sla_master', function (Blueprint $t) {
            $t->id();
            $t->string('kode_sla', 50)->unique();
            $t->string('nama_sla', 150);
            $t->string('jenis_layanan', 100);
            $t->text('deskripsi')->nullable();
            $t->enum('status', ['Active', 'Inactive'])->default('Active');
            $t->timestamps();
        });

        Schema::create('sla_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sla_id')->unique()->constrained('sla_master')->restrictOnDelete();
            $t->decimal('target_uptime', 5, 2);
            $t->integer('response_time')->comment('menit');
            $t->integer('resolution_time')->comment('menit');
            $t->integer('max_latency')->nullable()->comment('ms');
            $t->decimal('max_packet_loss', 5, 2)->nullable()->comment('%');
            $t->integer('max_jitter')->nullable()->comment('ms');
            $t->timestamps();
        });

        Schema::create('sla_contracts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sla_id')->constrained('sla_master')->restrictOnDelete();
            $t->string('kode_kontrak', 100)->unique();
            $t->string('nama_pelanggan', 150);
            $t->enum('jenis_kontrak', ['Customer', 'Vendor', 'Internal'])->default('Customer');
            $t->date('tanggal_mulai');
            $t->date('tanggal_berakhir');
            $t->decimal('nilai_kontrak', 15, 2)->nullable();
            $t->string('dokumen_kontrak')->nullable()->comment('berkas di storage/app/private');
            $t->enum('status', ['Draft', 'Active', 'Expired', 'Cancelled'])->default('Draft');
            $t->timestamps();
        });

        Schema::create('sla_priorities', function (Blueprint $t) {
            $t->id();
            $t->string('kode_prioritas', 20)->unique();
            $t->string('nama_prioritas', 50);
            $t->integer('response_time')->comment('menit');
            $t->integer('resolution_time')->comment('menit');
            $t->text('deskripsi')->nullable();
            $t->enum('status', ['Active', 'Inactive'])->default('Active');
            $t->timestamps();
        });

        Schema::create('sla_incidents', function (Blueprint $t) {
            $t->id();
            $t->string('kode_ticket', 50)->unique();
            $t->foreignId('contract_id')->constrained('sla_contracts')->restrictOnDelete();
            $t->foreignId('priority_id')->constrained('sla_priorities')->restrictOnDelete();
            $t->string('nama_gangguan', 150);
            $t->text('deskripsi')->nullable();
            $t->dateTime('waktu_laporan')->index();
            $t->dateTime('waktu_respons')->nullable();
            $t->dateTime('waktu_penyelesaian')->nullable();
            $t->integer('response_duration')->nullable()->comment('menit');
            $t->integer('resolution_duration')->nullable()->comment('menit');
            $t->enum('status_sla', ['Within SLA', 'Breached'])->default('Within SLA');
            $t->enum('status_ticket', ['Open', 'Progress', 'Resolved', 'Closed'])->default('Open');
            $t->timestamps();
        });

        Schema::create('sla_escalations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('priority_id')->constrained('sla_priorities')->restrictOnDelete();
            $t->integer('level');
            $t->string('nama_level', 100);
            $t->string('penanggung_jawab', 150);
            $t->integer('batas_waktu')->comment('menit');
            $t->boolean('notifikasi')->default(true);
            $t->enum('status', ['Active', 'Inactive'])->default('Active');
            $t->timestamps();
            $t->unique(['priority_id', 'level']);
        });

        Schema::create('sla_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contract_id')->constrained('sla_contracts')->restrictOnDelete();
            $t->date('periode_mulai');
            $t->date('periode_akhir');
            $t->integer('total_ticket')->default(0);
            $t->integer('ticket_selesai')->default(0);
            $t->integer('ticket_breached')->default(0);
            $t->decimal('uptime_percentage', 5, 2)->nullable();
            $t->decimal('compliance_percentage', 5, 2);
            $t->integer('rata_response_time')->nullable()->comment('menit');
            $t->integer('rata_resolution_time')->nullable()->comment('menit');
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->unique(['contract_id', 'periode_mulai', 'periode_akhir']);
        });
    }

    public function down(): void
    {
        foreach (['reports', 'escalations', 'incidents', 'priorities', 'contracts', 'targets', 'master'] as $t) {
            Schema::dropIfExists("sla_{$t}");
        }
    }
};
