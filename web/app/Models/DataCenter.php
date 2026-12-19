<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kode_dc', 'nama_dc', 'alamat', 'gedung', 'lantai', 'pic', 'kontak', 'status', 'keterangan'])]
class DataCenter extends Model
{
    protected $table = 'md_data_center_dc';

    public function rak(): HasMany
    {
        return $this->hasMany(Rak::class, 'data_center_id');
    }

    /** DC001, DC002, ...: nomor terbesar yang ada + 1. */
    public static function kodeBerikutnya(): string
    {
        $maks = self::where('kode_dc', 'like', 'DC%')->pluck('kode_dc')
            ->map(fn (string $k) => preg_match('/^DC(\d+)$/', $k, $m) ? (int) $m[1] : 0)->max() ?? 0;

        return 'DC'.str_pad((string) ($maks + 1), 3, '0', STR_PAD_LEFT);
    }
}
