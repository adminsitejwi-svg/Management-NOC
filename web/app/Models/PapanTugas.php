<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Satu tugas atau sub tugas. Yang dihapus masih bisa dipulihkan lewat "Show deleted tasks". */
#[Fillable(['daftar_id', 'induk_id', 'judul', 'detail', 'tanggal', 'jam', 'tenggat', 'ulangi', 'prioritas', 'label', 'petugas_id', 'urutan', 'selesai_pada'])]
class PapanTugas extends Model
{
    use SoftDeletes;

    public const ULANGI = ['harian', 'mingguan', 'bulanan', 'tahunan'];

    public const DELETED_AT = 'dihapus_pada';

    protected $table = 'd_papan_tugas';

    protected $casts = ['label' => 'array', 'selesai_pada' => 'datetime', 'prioritas' => 'integer', 'tanggal' => 'date:Y-m-d', 'tenggat' => 'date:Y-m-d'];

    public function daftar(): BelongsTo
    {
        return $this->belongsTo(PapanDaftar::class, 'daftar_id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id');
    }

    public function lampiran(): HasMany
    {
        return $this->hasMany(PapanLampiran::class, 'tugas_id');
    }
}
