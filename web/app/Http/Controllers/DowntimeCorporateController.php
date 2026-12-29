<?php

namespace App\Http\Controllers;

use App\Models\DowntimePelanggan;
use App\Models\Pelanggan;
use Illuminate\Support\Collection;

/** Downtime All Customer > Corporate: sama dengan Retail, ditambah vendor dari Data Pelanggan (kolom, isian, dan navbar). */
class DowntimeCorporateController extends DowntimeController
{
    protected const SEGMEN = 'corporate';

    /** Vendor di Data Pelanggan, ditambah yang masih dipakai data gangguan walau sudah dihapus atau berganti nama di sana. */
    protected function vendor(): Collection
    {
        return Pelanggan::daftarVendor()
            ->concat(DowntimePelanggan::where('segmen', self::SEGMEN)->whereNotNull('vendor')->distinct()->pluck('vendor'))
            ->unique(fn (string $v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
