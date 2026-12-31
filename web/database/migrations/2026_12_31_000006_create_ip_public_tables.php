<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Teknis > Data IP Address. Nama tabel dan kolomnya sama dengan Data IP Public di portal dev.jwi.id. */
return new class extends Migration
{
    public function up(): void
    {
        $waktu = function (Blueprint $table) {
            $table->dateTime('created_at')->nullable()->useCurrent();
            $table->dateTime('updated_at')->nullable();
        };

        Schema::create('md_ip_public_judul', function (Blueprint $table) use ($waktu) {
            $table->increments('id');
            $table->string('perusahaan', 100);
            $table->string('judul', 150);
            $waktu($table);
            $table->unique(['perusahaan', 'judul'], 'uniq_perusahaan_judul');
        });
        Schema::create('md_ip_public_subjudul', function (Blueprint $table) use ($waktu) {
            $table->increments('id');
            $table->unsignedInteger('judul_id')->index('idx_subjudul_judul');
            $table->unsignedInteger('parent_id')->nullable()->index('idx_parent_id'); // null = langsung di bawah Judul
            $table->string('sub_judul', 150);
            $waktu($table);
            $table->unique(['judul_id', 'parent_id', 'sub_judul'], 'uniq_judul_parent_subjudul');
        });
        Schema::create('d_ip_public_subnet', function (Blueprint $table) use ($waktu) {
            $table->increments('id');
            $table->unsignedInteger('judul_id')->index('idx_subnet_judul');
            $table->unsignedInteger('subjudul_id')->nullable()->index('idx_subjudul_id');
            $table->string('subnet', 50)->unique('uniq_subnet');
            $table->text('deskripsi')->nullable();
            $waktu($table);
        });
        Schema::create('d_ip_public_host', function (Blueprint $table) use ($waktu) {
            $table->increments('id');
            $table->unsignedInteger('subnet_id')->index('idx_subnet_id');
            $table->string('ip_address', 45);
            $table->string('hostname', 150); // boleh '' kalau hasil impor hanya berisi description
            $table->text('deskripsi')->nullable();
            $waktu($table);
            $table->unique(['subnet_id', 'ip_address'], 'uniq_subnet_ip');
        });
    }

    public function down(): void
    {
        foreach (['d_ip_public_host', 'd_ip_public_subnet', 'md_ip_public_subjudul', 'md_ip_public_judul'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
