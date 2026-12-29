<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Satu pelanggan di Data Pelanggan: nama vendor, CID, dan catatan. */
class Pelanggan extends Model
{
    protected $table = 'd_pelanggan';

    protected $fillable = ['nama_vendor', 'cid', 'note'];

    /** Nama vendor tanpa kembar, urut abjad: navbar Data Pelanggan dan pilihan di Downtime Corporate. */
    public static function daftarVendor(): Collection
    {
        return self::distinct()->pluck('nama_vendor')
            ->unique(fn (string $v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
