<?php

namespace App\Models;

class InstallationReport extends LaporanTeknis
{
    public const NAMA = 'Installation Report';

    public const RUTE = 'instalasi';

    public const KOLOM_NOMOR = 'install_id';

    public const AWALAN = 'INS';

    public const MARGIN = '25.05mm 0 25.4mm';

    protected $table = 'd_installation_report';
}
