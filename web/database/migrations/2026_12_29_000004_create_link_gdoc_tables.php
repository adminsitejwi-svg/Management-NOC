<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Link GDOC: susunannya sama dengan database/d_link_gdoc.sql di portal-toko3, ditambah kolom pemilik.
   id di bawah 500.000.000 = data dari dev.jwi.id (App\Services\Sinkron), sisanya dibuat di sini. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_link_gdoc_judul', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('user_id');           // pembuat; untuk data dari portal ini id akun portal
            $t->boolean('publik')->default(false);    // dibuat Administrator: semua akun bisa melihat
            $t->string('judul', 150);
            $t->string('pemilik', 150)->nullable();   // nama akun portal, hanya untuk data dari portal
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->index(['user_id', 'publik']);
        });
        Schema::create('md_link_gdoc_subjudul', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('judul_id');
            $t->unsignedInteger('parent_id')->nullable();
            $t->string('sub_judul', 150);
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->index(['judul_id', 'parent_id']);
        });
        Schema::create('d_link_gdoc', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('judul_id');
            $t->unsignedInteger('subjudul_id')->nullable();
            $t->string('nama', 150);
            $t->string('link', 2000);
            $t->text('keterangan')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->index(['judul_id', 'subjudul_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('d_link_gdoc');
        Schema::dropIfExists('md_link_gdoc_subjudul');
        Schema::dropIfExists('md_link_gdoc_judul');
    }
};
