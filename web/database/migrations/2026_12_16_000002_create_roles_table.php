<?php

use App\Services\MenuSamping;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->unique();
            $table->string('keterangan')->nullable();
            $table->boolean('admin')->default(false); // semua halaman
            $table->boolean('bawaan')->default(false); // dipakai akun yang baru mendaftar
            $table->json('halaman')->nullable();
            $table->timestamps();
        });

        $waktu = ['created_at' => now(), 'updated_at' => now()];
        $admin = DB::table('roles')->insertGetId(['nama' => 'Administrator', 'admin' => true] + $waktu);
        // Role User awalnya membuka semua halaman, sama seperti sebelum ada hak akses.
        $user = DB::table('roles')->insertGetId([
            'nama' => 'User', 'bawaan' => true, 'halaman' => json_encode(app(MenuSamping::class)->kunci()),
        ] + $waktu);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('email')->constrained('roles')->restrictOnDelete();
            $table->json('halaman')->nullable()->after('role_id'); // akses khusus; kosong = ikut role
        });

        DB::table('users')->update(['role_id' => $user]);
        DB::table('users')->where('role', 'administrator')->update(['role_id' => $admin]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('email');
        });
        DB::table('users')->whereIn('role_id', DB::table('roles')->where('admin', true)->select('id'))->update(['role' => 'administrator']);
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('halaman');
        });
        Schema::dropIfExists('roles');
    }
};
