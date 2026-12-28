<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dasar laporan Technical Support Report (Survey, Installation, Troubleshoot Report, dan Preventive Maintenance). */
abstract class LaporanTeknis extends Model
{
    public const ZONA = 'Asia/Jakarta';

    /** Selain pilihan ini = isian bebas dari pilihan "Dll". */
    public const TIPE_BISNIS = ['Corporate', 'Personal', 'Government'];

    public const JENIS_LAYANAN = ['FO', 'Wireless', 'VSAT'];

    /** Diisi tiap laporan: judulnya; nama rute, folder view, dan folder foto; kolom dan awalan nomornya; margin PDF (atas, samping, bawah). */
    public const NAMA = '';

    public const RUTE = '';

    public const KOLOM_NOMOR = '';

    public const AWALAN = '';

    public const MARGIN = '';

    protected $guarded = ['id'];

    protected $casts = ['lampiran' => 'array'];

    public function nomor(): string
    {
        return $this->{static::KOLOM_NOMOR};
    }

    /** Misalnya SVR-24/12/2026-001; nomor urutnya lanjut antar hari dan kembali ke 001 setiap ganti bulan. */
    public static function nomorBaru(): string
    {
        $kini = now(self::ZONA);
        $akhir = static::where(static::KOLOM_NOMOR, 'like', static::AWALAN.'-__/'.$kini->format('m/Y').'-%')->pluck(static::KOLOM_NOMOR)
            ->map(fn (string $n) => (int) substr($n, strrpos($n, '-') + 1))->max();

        return static::AWALAN.'-'.$kini->format('d/m/Y').'-'.str_pad((string) ($akhir + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Isian satu poin per baris; nomor atau bullet di depannya dibuang karena dokumennya menomori ulang. */
    public function poin(string $kolom): array
    {
        return array_values(array_filter(array_map(
            fn (string $b) => trim(preg_replace('/^\s*(\d+[.)]|[-•*])\s+/u', '', $b)),
            preg_split('/\R/', (string) $this->{$kolom})
        ), 'strlen'));
    }
}
