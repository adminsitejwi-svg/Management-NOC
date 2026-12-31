<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Support\Collection;

/** Downtime All Customer > Corporate: sama dengan Retail, ditambah vendor dari Data Vendor (kolom dan isian). */
class DowntimeCorporateController extends DowntimeController
{
    protected const SEGMEN = 'corporate';

    protected const RUTE = 'downtime-corporate';

    protected const JUDUL = 'Downtime Corporate';

    protected const KETERANGAN = 'Rekap gangguan pelanggan corporate per vendor dan bulan: durasi, problem, action, solver, dan pemakaian backup';

    /** Vendor di Data Vendor, ditambah yang masih dipakai data gangguan walau sudah dihapus atau berganti nama di sana. */
    protected function vendor(): Collection
    {
        return Vendor::daftarVendor()
            ->concat($this->data()->whereNotNull('vendor')->distinct()->pluck('vendor'))
            ->unique(fn (string $v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
