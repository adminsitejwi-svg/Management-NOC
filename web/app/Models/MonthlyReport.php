<?php

namespace App\Models;

/** Satu gangguan di Monthly Report: sama dengan Downtime Corporate, tetapi tabelnya sendiri dan tanpa segmen. */
class MonthlyReport extends DowntimePelanggan
{
    protected $table = 'd_monthly_report';

    protected function pakaiVendor(): bool
    {
        return true;
    }
}
