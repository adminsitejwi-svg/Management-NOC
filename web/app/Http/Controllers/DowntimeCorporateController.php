<?php

namespace App\Http\Controllers;

use App\Models\DowntimePelanggan;
use App\Models\Vendor;
use Illuminate\Support\Collection;

/** Downtime All Customer > Corporate: sama dengan Retail, ditambah vendor dari Data Vendor (kolom, isian, dan navbar). */
class DowntimeCorporateController extends DowntimeController
{
    protected const SEGMEN = 'corporate';

    /** Vendor di Data Vendor, ditambah yang masih dipakai data gangguan walau sudah dihapus atau berganti nama di sana. */
    protected function vendor(): Collection
    {
        return Vendor::daftarVendor()
            ->concat(DowntimePelanggan::where('segmen', self::SEGMEN)->whereNotNull('vendor')->distinct()->pluck('vendor'))
            ->unique(fn (string $v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
