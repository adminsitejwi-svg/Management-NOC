<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['modul_id', 'judul', 'isi', 'gambar', 'urutan'])]
class ModulBab extends SopLangkah
{
    protected $table = 'd_modul_bab';

    public function alamatGambar(): ?string
    {
        return $this->gambar === null ? null : route('modul.gambar', [$this->modul_id, $this->id, 'v' => pathinfo($this->gambar, PATHINFO_FILENAME)]);
    }
}
