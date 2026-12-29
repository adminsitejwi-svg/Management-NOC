<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Wiki JWI: susunannya sama dengan database/d_wiki.sql di portal-toko3. */
return new class extends Migration
{
    private const TABEL = ['d_wiki', 'd_wiki_rak_buku', 'd_wiki_revisi', 'd_wiki_draft', 'd_wiki_tag', 'd_wiki_komentar', 'd_wiki_gambar', 'd_wiki_lampiran', 'd_wiki_favorit', 'd_wiki_pantau', 'd_wiki_notifikasi', 'd_wiki_dilihat', 'd_wiki_aktivitas', 'd_wiki_izin', 'd_wiki_referensi', 'd_wiki_pengaturan', 'd_wiki_sinkron'];

    public function up(): void
    {
        // Semua isi wiki: rak, buku, bab, halaman (dibedakan kolom tipe)
        Schema::create('d_wiki', function (Blueprint $table) {
            $table->increments('id');
            $table->enum('tipe', ['rak', 'buku', 'bab', 'halaman']);
            $table->unsignedInteger('buku_id')->nullable();
            $table->unsignedInteger('bab_id')->nullable();
            $table->string('judul', 255);
            $table->text('deskripsi')->nullable();
            $table->unsignedInteger('sampul_id')->nullable();
            $table->integer('urutan')->default(0);
            $table->longText('html')->nullable();
            $table->longText('markdown')->nullable();
            $table->longText('teks')->nullable();
            $table->enum('editor', ['wysiwyg', 'markdown'])->default('wysiwyg');
            $table->boolean('template')->default(false);
            $table->unsignedInteger('template_id')->nullable();
            $table->integer('jml_revisi')->default(0);
            $table->integer('pemilik_id')->nullable();
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->unsignedInteger('hapus_id')->nullable(); // id item yang dihapus (isi buku ikut terhapus bersama bukunya)
            $table->index(['tipe', 'deleted_at']);
            $table->index(['buku_id', 'urutan']);
            $table->index('bab_id');
            $table->index('hapus_id');
        });

        // Buku bisa berada di beberapa rak
        Schema::create('d_wiki_rak_buku', function (Blueprint $table) {
            $table->unsignedInteger('rak_id');
            $table->unsignedInteger('buku_id');
            $table->integer('urutan')->default(0);
            $table->index('buku_id');
            $table->primary(['rak_id', 'buku_id']);
        });

        Schema::create('d_wiki_revisi', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('halaman_id');
            $table->integer('nomor');
            $table->string('judul', 255);
            $table->longText('html')->nullable();
            $table->longText('markdown')->nullable();
            $table->string('editor', 10)->default('wysiwyg');
            $table->string('ringkasan', 180)->nullable();
            $table->integer('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->index(['halaman_id', 'nomor']);
        });

        // Draft otomatis per akun (halaman_id NULL = halaman baru yang belum disimpan)
        Schema::create('d_wiki_draft', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->unsignedInteger('halaman_id')->nullable();
            $table->unsignedInteger('buku_id')->nullable();
            $table->unsignedInteger('bab_id')->nullable();
            $table->string('judul', 255)->nullable();
            $table->longText('html')->nullable();
            $table->longText('markdown')->nullable();
            $table->string('editor', 10)->default('wysiwyg');
            $table->dateTime('updated_at')->nullable();
            $table->index(['user_id', 'halaman_id']);
            $table->index('halaman_id');
        });

        Schema::create('d_wiki_tag', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('item_id');
            $table->string('nama', 100);
            $table->string('nilai', 100)->default('');
            $table->integer('urutan')->default(0);
            $table->index('item_id');
            $table->index(['nama', 'nilai']);
        });

        Schema::create('d_wiki_komentar', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('halaman_id');
            $table->unsignedInteger('induk_id')->nullable();
            $table->text('isi');
            $table->boolean('arsip')->default(false);
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index('halaman_id');
        });

        Schema::create('d_wiki_gambar', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('halaman_id')->nullable();
            $table->enum('jenis', ['gambar', 'drawio', 'sampul'])->default('gambar');
            $table->string('nama', 255);
            $table->string('file', 100);
            $table->string('mime', 50);
            $table->unsignedInteger('ukuran')->default(0);
            $table->integer('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->index('halaman_id');
        });

        // Lampiran halaman: file (kolom file) atau link (kolom link)
        Schema::create('d_wiki_lampiran', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('halaman_id');
            $table->string('nama', 255);
            $table->string('file', 100)->nullable();
            $table->string('link', 2000)->nullable();
            $table->unsignedInteger('ukuran')->default(0);
            $table->integer('urutan')->default(0);
            $table->integer('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->index('halaman_id');
        });

        Schema::create('d_wiki_favorit', function (Blueprint $table) {
            $table->integer('user_id');
            $table->unsignedInteger('item_id');
            $table->dateTime('created_at')->nullable();
            $table->index('item_id');
            $table->primary(['user_id', 'item_id']);
        });

        // Pantau: baru = halaman baru; pembaruan = + halaman diubah; komentar = + komentar; abaikan = tanpa notifikasi
        Schema::create('d_wiki_pantau', function (Blueprint $table) {
            $table->integer('user_id');
            $table->unsignedInteger('item_id');
            $table->enum('level', ['abaikan', 'baru', 'pembaruan', 'komentar']);
            $table->index('item_id');
            $table->primary(['user_id', 'item_id']);
        });

        Schema::create('d_wiki_notifikasi', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->unsignedInteger('item_id');
            $table->integer('pelaku_id')->nullable();
            $table->string('pesan', 255);
            $table->boolean('dibaca')->default(false);
            $table->dateTime('created_at')->nullable();
            $table->index(['user_id', 'dibaca']);
        });

        Schema::create('d_wiki_dilihat', function (Blueprint $table) {
            $table->integer('user_id');
            $table->unsignedInteger('item_id');
            $table->integer('jumlah')->default(1);
            $table->dateTime('terakhir');
            $table->index('item_id');
            $table->primary(['user_id', 'item_id']);
        });

        Schema::create('d_wiki_aktivitas', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id')->nullable();
            $table->string('aksi', 40);
            $table->unsignedInteger('item_id')->nullable();
            $table->string('tipe', 10)->nullable();
            $table->string('judul', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at');
            $table->index('item_id');
            $table->index('created_at');
        });

        // Izin per item. Tidak ada baris = ikut induknya. role_id 0 = role lainnya.
        Schema::create('d_wiki_izin', function (Blueprint $table) {
            $table->unsignedInteger('item_id');
            $table->unsignedInteger('role_id');
            $table->boolean('lihat')->default(false);
            $table->boolean('buat')->default(false);
            $table->boolean('ubah')->default(false);
            $table->boolean('hapus')->default(false);
            $table->primary(['item_id', 'role_id']);
        });

        // Tautan antar isi & gambar yang dipakai (diisi otomatis setiap halaman disimpan)
        Schema::create('d_wiki_referensi', function (Blueprint $table) {
            $table->unsignedInteger('dari_id');
            $table->enum('ke_jenis', ['item', 'gambar']);
            $table->unsignedInteger('ke_id');
            $table->index(['ke_jenis', 'ke_id']);
            $table->primary(['dari_id', 'ke_jenis', 'ke_id']);
        });

        Schema::create('d_wiki_pengaturan', function (Blueprint $table) {
            $table->string('kunci', 50)->primary();
            $table->text('nilai')->nullable();
        });

        // Pasangan isi wiki dengan wiki.jwi.id
        Schema::create('d_wiki_sinkron', function (Blueprint $table) {
            $table->string('kunci', 80)->primary(); // halaman:12, buku:3, bab:4, rak:1, gambar:<md5 alamat>, lampiran:5
            $table->unsignedInteger('lokal_id');
            $table->string('versi', 80)->default(''); // updated_at di sumber saat terakhir disalin
            $table->integer('revisi')->default(0); // jml_revisi lokal saat terakhir disalin; berbeda = pernah diubah di portal
            $table->boolean('bentrok')->default(false); // berubah di kedua sisi
            $table->string('url', 500)->nullable();
            $table->string('oleh', 150)->nullable();
            $table->index('lokal_id');
        });
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), self::TABEL);
    }
};
