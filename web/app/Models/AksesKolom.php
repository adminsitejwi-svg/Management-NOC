<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Kolom buatan pengguna di satu sheet Akses Perangkat. */
#[Fillable(['jenis', 'nama'])]
class AksesKolom extends Model
{
    protected $table = 'd_akses_kolom';

    /** Nama kolom di halaman dan di AksesPerangkat::$tambahan. */
    public function kunci(): string
    {
        return "k{$this->id}";
    }
}
