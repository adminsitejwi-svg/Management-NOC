<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Pelanggan (Master Data): nama vendor, CID, dan catatan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_pelanggan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_vendor', 150);
            $table->string('cid', 100);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['nama_vendor', 'cid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_pelanggan');
    }
};
