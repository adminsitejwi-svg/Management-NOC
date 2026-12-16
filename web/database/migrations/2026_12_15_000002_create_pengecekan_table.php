<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengecekan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('host_id')->constrained('hosts')->cascadeOnDelete();
            $table->boolean('online');
            $table->double('latensi_ms')->nullable();
            $table->string('pesan', 190)->nullable();
            $table->dateTime('dicek_pada')->index();

            $table->index(['host_id', 'dicek_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengecekan');
    }
};
