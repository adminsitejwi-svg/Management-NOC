<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nama tabel & kolom sama dengan Device Monitoring di portal dev.jwi.id, supaya datanya bisa disalin (pantau:impor). Waktunya WIB. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_device_judul', function (Blueprint $t) {
            $t->increments('id');
            $t->string('pt', 60);
            $t->unsignedInteger('parent_id')->nullable();
            $t->string('nama', 150);
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->index(['pt', 'parent_id']);
        });

        Schema::create('d_device_monitoring', function (Blueprint $t) {
            $t->increments('id');
            $t->string('hostname', 150)->unique();
            $t->string('ip_address', 45)->unique();
            $t->string('vendor', 100);
            $t->string('model', 150)->nullable();
            $t->string('device_group', 100);
            $t->string('lokasi')->nullable();
            $t->text('deskripsi')->nullable();
            $t->string('pt', 60)->nullable();
            $t->unsignedInteger('judul_id')->nullable();
            $t->string('snmp_version', 5)->default('v2c');
            $t->unsignedSmallInteger('snmp_port')->default(161);
            $t->text('snmp_community')->nullable()->comment('terenkripsi');
            $t->unsignedInteger('polling_interval')->default(60)->comment('detik');
            $t->boolean('snmp_enabled')->default(true);
            $t->boolean('monitoring_enabled')->default(true);
            $t->string('status', 10)->default('Unknown');
            $t->unsignedInteger('response_ms')->nullable();
            $t->string('sys_name')->nullable();
            $t->text('sys_descr')->nullable();
            $t->unsignedBigInteger('sys_uptime')->nullable()->comment('1/100 detik');
            $t->string('sys_contact')->nullable();
            $t->string('sys_location')->nullable();
            $t->unsignedInteger('if_number')->nullable();
            $t->dateTime('last_poll')->nullable();
            $t->dateTime('last_up')->nullable();
            $t->string('last_error')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->index(['pt', 'judul_id']);
        });

        Schema::create('d_device_monitoring_log', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('device_id')->index();
            $t->string('status', 10);
            $t->string('pesan')->nullable();
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('d_device_interface', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('device_id');
            $t->unsignedInteger('if_index');
            $t->string('if_name')->nullable();
            $t->string('if_descr')->nullable();
            $t->string('if_alias')->nullable();
            $t->unsignedInteger('speed_mbps')->nullable();
            $t->unsignedTinyInteger('admin_status')->nullable();
            $t->unsignedTinyInteger('oper_status')->nullable();
            $t->unsignedTinyInteger('counter_bit')->default(64);
            $t->unsignedBigInteger('in_octets')->nullable();
            $t->unsignedBigInteger('out_octets')->nullable();
            $t->dateTime('counter_at')->nullable();
            $t->unsignedBigInteger('rx_bps')->nullable();
            $t->unsignedBigInteger('tx_bps')->nullable();
            $t->dateTime('traffic_at')->nullable();
            $t->dateTime('last_seen')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->unique(['device_id', 'if_index']);
        });

        Schema::create('d_device_interface_traffic', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('device_id')->index();
            $t->unsignedInteger('interface_id');
            $t->unsignedBigInteger('rx_bps')->default(0);
            $t->unsignedBigInteger('tx_bps')->default(0);
            $t->boolean('down')->default(false);
            $t->dateTime('checked_at')->index();
            // Grafik 24 jam dibaca langsung dari indeks ini; tabelnya bisa jutaan baris.
            $t->index(['interface_id', 'checked_at', 'rx_bps', 'tx_bps'], 'idx_interface_checked');
        });

        Schema::create('d_device_nms_metric', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('device_id');
            $t->string('ping_status', 10)->default('Down');
            $t->string('ping_source', 5)->default('icmp');
            $t->decimal('latency_ms', 10, 2)->nullable();
            $t->decimal('packet_loss', 5, 2)->nullable();
            $t->boolean('snmp_ok')->default(false);
            $t->decimal('cpu_usage', 5, 2)->nullable();
            $t->decimal('memory_usage', 5, 2)->nullable();
            $t->unsignedBigInteger('memory_used')->nullable();
            $t->unsignedBigInteger('memory_total')->nullable();
            $t->unsignedBigInteger('uptime_ticks')->nullable();
            $t->dateTime('checked_at')->index();
            $t->index(['device_id', 'checked_at']);
        });

        // skala: 1 = per jam, 2 = per hari
        Schema::create('d_device_interface_rekap', function (Blueprint $t) {
            $t->unsignedInteger('interface_id');
            $t->unsignedTinyInteger('skala');
            $t->dateTime('waktu');
            $t->unsignedInteger('device_id')->index();
            $t->unsignedInteger('sampel')->default(0);
            $t->unsignedInteger('down')->default(0);
            foreach (['rx_avg', 'tx_avg', 'rx_min', 'tx_min', 'total_min', 'rx_max', 'tx_max', 'total_max'] as $k) {
                $t->unsignedBigInteger($k)->nullable();
            }
            $t->primary(['interface_id', 'skala', 'waktu']);
            $t->index(['skala', 'waktu']);
        });

        Schema::create('d_device_nms_rekap', function (Blueprint $t) {
            $t->unsignedInteger('device_id');
            $t->unsignedTinyInteger('skala');
            $t->dateTime('waktu');
            foreach (['sampel', 'ping_down', 'snmp_down'] as $k) {
                $t->unsignedInteger($k)->default(0);
            }
            foreach (['ping' => 10, 'loss' => 5, 'cpu' => 5, 'mem' => 5] as $k => $panjang) {
                foreach (['avg', 'min', 'max'] as $jenis) {
                    $t->decimal("{$k}_{$jenis}", $panjang, 2)->nullable();
                }
            }
            foreach (['free', 'uptime'] as $k) {
                foreach (['avg', 'min', 'max'] as $jenis) {
                    $t->bigInteger("{$k}_{$jenis}")->nullable();
                }
            }
            $t->primary(['device_id', 'skala', 'waktu']);
            $t->index(['skala', 'waktu']);
        });
    }

    public function down(): void
    {
        foreach (['d_device_nms_rekap', 'd_device_interface_rekap', 'd_device_nms_metric', 'd_device_interface_traffic', 'd_device_interface', 'd_device_monitoring_log', 'd_device_monitoring', 'md_device_judul'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
