<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarisInsiden extends Model
{
    public const ZONA = 'Asia/Jakarta';

    public $timestamps = false;

    protected $table = 'insiden_baris';

    protected $fillable = ['urutan', 'waktu', 'informasi'];

    protected $casts = ['waktu' => 'immutable_datetime'];

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(LaporanInsiden::class, 'laporan_id');
    }

    public function wib(): CarbonImmutable
    {
        return $this->waktu->setTimezone(self::ZONA);
    }
}
