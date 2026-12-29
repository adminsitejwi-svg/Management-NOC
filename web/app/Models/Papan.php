<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Papan di halaman To-Do List. */
#[Fillable(['user_id', 'nama', 'latar', 'utama'])]
class Papan extends Model
{
    public const WARNA = ['merah', 'jingga', 'kuning', 'hijau', 'toska', 'biru', 'ungu', 'merah-muda', 'abu'];

    /** Nama bawaan papan utama; tampil sesuai bahasa selama belum diganti. */
    public const NAMA_UTAMA = 'To-Do List';

    protected $table = 'd_papan';

    protected $casts = ['utama' => 'boolean'];

    public function daftar(): HasMany
    {
        return $this->hasMany(PapanDaftar::class);
    }
}
