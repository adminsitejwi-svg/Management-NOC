<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['kode_interkoneksi', 'customer', 'data_center_id', 'sumber', 'tujuan', 'label_kabel', 'status', 'note', 'file_dokumen', 'file_dokumen_asli'])]
class Interkoneksi extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'd_interkoneksi';
}
