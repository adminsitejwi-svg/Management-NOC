<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alert Center + lonceng di navbar. Diisi App\Services\Pemantauan\Alert setiap device di-polling. Waktunya WIB. */
return new class extends Migration
{
    public function up(): void
    {
        // Satu baris per kejadian; selama masih open/acknowledged hanya last_seen yang diperbarui.
        Schema::create('d_device_alert', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('device_id')->index();
            $t->unsignedInteger('interface_id')->nullable()->index();
            $t->string('alert_key', 150)->comment('mis. device:1:offline / interface:9:down');
            $t->string('alert_type', 50);
            $t->string('severity', 10)->default('warning');
            $t->string('title');
            $t->decimal('metric_value', 16, 4)->nullable();
            $t->decimal('threshold_value', 16, 4)->nullable();
            $t->string('status', 15)->default('open');
            $t->dateTime('first_seen');
            $t->dateTime('last_seen')->index();
            $t->dateTime('resolved_at')->nullable();
            $t->dateTime('acknowledged_at')->nullable();
            $t->string('acknowledged_by')->nullable();
            $t->index(['status', 'severity']);
        });

        // event_type: 'alert' saat gangguan baru, 'recovery' saat pulih
        Schema::create('d_device_notifikasi', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('alert_id');
            $t->unsignedInteger('device_id')->index();
            $t->string('event_type', 10);
            $t->dateTime('created_at');
            $t->unique(['alert_id', 'event_type']);
        });

        // Per akun: notifikasi sampai id ini sudah dibaca.
        Schema::create('d_device_notifikasi_baca', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('notifikasi_id')->default(0);
        });

        // Interface yang tidak perlu alert; monitoring-nya tetap jalan.
        Schema::create('d_device_alert_exclude', function (Blueprint $t) {
            $t->unsignedInteger('interface_id')->primary();
            $t->string('created_by')->nullable();
            $t->dateTime('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['d_device_alert_exclude', 'd_device_notifikasi_baca', 'd_device_notifikasi', 'd_device_alert'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
