<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Daftar (kolom) tugas di satu papan. */
#[Fillable(['papan_id', 'nama', 'warna', 'sortir', 'utama', 'urutan'])]
class PapanDaftar extends Model
{
    public const SORTIR = ['manual', 'tanggal', 'abjad', 'diperbarui', 'prioritas'];

    protected $table = 'd_papan_daftar';

    protected $casts = ['utama' => 'boolean'];

    public function papan(): BelongsTo
    {
        return $this->belongsTo(Papan::class);
    }

    public function tugas(): HasMany
    {
        return $this->hasMany(PapanTugas::class, 'daftar_id');
    }
}
