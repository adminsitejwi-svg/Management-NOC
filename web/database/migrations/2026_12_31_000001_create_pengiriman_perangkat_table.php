<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pengiriman Perangkat (Device Delivery). Pilihan asal, tujuan, perangkat, ekspedisi, dan status ada di App\Models\PengirimanPerangkat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('d_pengiriman_perangkat', function (Blueprint $t) {
            $t->id();
            $t->string('nomor_resi', 100)->nullable()->comment('Nomor tracking ekspedisi; boleh kosong untuk kurir internal');
            $t->date('tanggal_kirim')->index()->comment('Tanggal perangkat dikirim');
            $t->string('pengirim', 100)->comment('PIC pengiriman');
            $t->string('penerima', 100)->comment('PIC penerima');
            $t->string('asal', 50)->comment('Kantor / POP / BTS');
            $t->string('tujuan', 50)->comment('Kantor / POP / BTS');
            $t->string('perangkat', 50)->comment('Router, ONT, Switch, SFP');
            $t->string('ekspedisi', 50)->comment('JNE, J&T, Kurir Internal');
            $t->string('status', 20)->default('Proses')->index()->comment('Proses / Diterima / Pending');
            $t->string('foto')->nullable()->comment('Bukti foto, letaknya di storage/app/private');
            $t->string('tanda_terima')->nullable()->comment('Bukti tanda terima, letaknya di storage/app/private');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_pengiriman_perangkat');
    }
};
