<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu judul di Modul Pembelajaran. Kolom buku = nama modulnya; langkah = bab-babnya. Aturannya sama dengan SOP. */
#[Fillable(['user_id', 'buku', 'judul', 'keterangan', 'selesai_pada'])]
class Modul extends Sop
{
    protected $table = 'd_modul';

    public function langkah(): HasMany
    {
        return $this->hasMany(ModulBab::class, 'modul_id')->orderBy('urutan')->orderBy('id');
    }

    public function alamat(): string
    {
        return $this->alamatBuku().'#judul-'.$this->id;
    }

    public function alamatBuku(): string
    {
        return route('modul.buku', ['judul' => $this->buku]);
    }
}
