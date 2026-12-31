<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Teknis > NetMon: kumpulan link website monitoring. Nama tabel dan kolomnya sama dengan portal dev.jwi.id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_netmon', function (Blueprint $table) {
            $table->increments('id');
            $table->string('judul', 150);
            $table->string('link', 500);
            $table->text('keterangan')->nullable();
            $table->dateTime('created_at')->nullable()->useCurrent();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('md_netmon');
    }
};
