<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['sop_id', 'judul', 'isi', 'gambar', 'urutan'])]
class SopLangkah extends Model
{
    protected $table = 'd_sop_langkah';

    /** Nama berkasnya selalu baru, jadi alamatnya ikut berganti saat gambarnya diganti. */
    public function alamatGambar(): ?string
    {
        return $this->gambar === null ? null : route('sop.gambar', [$this->sop_id, $this->id, 'v' => pathinfo($this->gambar, PATHINFO_FILENAME)]);
    }
}
