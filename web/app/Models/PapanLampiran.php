<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tugas_id', 'nama', 'berkas', 'ukuran'])]
class PapanLampiran extends Model
{
    protected $table = 'd_papan_lampiran';

    public function tugas(): BelongsTo
    {
        return $this->belongsTo(PapanTugas::class, 'tugas_id');
    }
}
