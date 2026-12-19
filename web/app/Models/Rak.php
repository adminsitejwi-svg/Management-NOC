<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['data_center_id', 'kode_rak', 'nama_rak', 'ukuran_u', 'tinggi_cm', 'lebar_cm', 'kedalaman_cm', 'lokasi_rak', 'kapasitas_listrik', 'status', 'keterangan'])]
class Rak extends Model
{
    protected $table = 'md_data_rak';

    public function perangkat(): HasMany
    {
        return $this->hasMany(PerangkatRak::class, 'data_rak_id');
    }
}
