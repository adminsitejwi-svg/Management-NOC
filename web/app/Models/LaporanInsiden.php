<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaporanInsiden extends Model
{
    public const STATUS = ['On Progress', 'Monitoring', 'Pending', 'Resolved'];

    public const SELESAI = 'Resolved';

    protected $table = 'insiden_laporan';

    protected $fillable = ['nomor', 'pelanggan', 'perusahaan', 'nama_head', 'tanda_tangan', 'stempel', 'status'];

    protected $casts = ['stempel' => 'boolean'];

    /** Kronologi, urutannya sesuai yang disusun di form. */
    public function baris(): HasMany
    {
        return $this->hasMany(BarisInsiden::class, 'laporan_id')->orderBy('urutan');
    }

    /** IR-21/12/2026-001; nomor urutnya lanjut antar hari dan kembali ke 001 setiap ganti bulan, seperti RFO ID. */
    public static function nomorBaru(): string
    {
        $kini = now(BarisInsiden::ZONA);
        $akhir = static::where('nomor', 'like', 'IR-__/'.$kini->format('m/Y').'-%')->pluck('nomor')
            ->map(fn (string $n) => (int) substr($n, strrpos($n, '-') + 1))->max();

        return 'IR-'.$kini->format('d/m/Y').'-'.str_pad((string) ($akhir + 1), 3, '0', STR_PAD_LEFT);
    }
}
