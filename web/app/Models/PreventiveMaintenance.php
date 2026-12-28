<?php

namespace App\Models;

class PreventiveMaintenance extends LaporanTeknis
{
    /** Pilihannya sama, urutannya mengikuti formulir maintenance. */
    public const TIPE_BISNIS = ['Personal', 'Corporate', 'Government'];

    public const NAMA = 'Preventive Maintenance';

    public const RUTE = 'preventif';

    public const KOLOM_NOMOR = 'pm_id';

    public const AWALAN = 'PM';

    public const MARGIN = '26.8mm 0 25.4mm';

    protected $table = 'd_preventive_maintenance';
}
