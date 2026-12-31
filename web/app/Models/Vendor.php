<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Satu baris di Data Vendor: nama vendor, CID, dan catatan. Tabelnya masih bernama d_pelanggan (dulu bagian dari Data Pelanggan). */
class Vendor extends Model
{
    protected $table = 'd_pelanggan';

    protected $fillable = ['nama_vendor', 'cid', 'note'];

    /** Nama vendor tanpa kembar, urut abjad: saran di form Data Vendor, serta pilihan vendor di Downtime Corporate dan Monthly Report. */
    public static function daftarVendor(): Collection
    {
        return self::distinct()->pluck('nama_vendor')
            ->unique(fn (string $v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
