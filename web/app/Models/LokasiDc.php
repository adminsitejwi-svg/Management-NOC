<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Data Center di halaman Data Center & Interkoneksi: satu baris = satu lokasi rak. Bukan Data Center milik Data Rak DC. */
#[Fillable(['nama_dc', 'alamat_dc', 'lokasi_rak'])]
class LokasiDc extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'md_data_center';

    public function interkoneksi(): HasMany
    {
        return $this->hasMany(Interkoneksi::class, 'data_center_id');
    }
}
