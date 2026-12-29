<?php

namespace App\Services\Wiki;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kode wiki berasal dari portal (CodeIgniter). Kelas ini dan Tabel menyediakan cara menulis query yang sama di atas
 * query builder Laravel, supaya isi wiki di sini tetap mudah disamakan dengan versi portal.
 */
class Basis
{
    public function table(string $nama): Tabel
    {
        return new Tabel($nama);
    }

    public function tableExists(string $nama): bool
    {
        return Schema::hasTable($nama);
    }

    public function insertID(): int
    {
        return (int) DB::getPdo()->lastInsertId();
    }

    public function escape(string $nilai): string
    {
        return DB::getPdo()->quote($nilai);
    }

    /** Untuk LIKE ... ESCAPE '!' */
    public function escapeLikeString(string $nilai): string
    {
        return Tabel::polosLike($nilai);
    }

    public function transStart(): void
    {
        DB::beginTransaction();
    }

    public function transComplete(): void
    {
        DB::commit();
    }
}
