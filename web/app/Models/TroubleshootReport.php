<?php

namespace App\Models;

class TroubleshootReport extends LaporanTeknis
{
    public const NAMA = 'Troubleshoot Report';

    public const RUTE = 'troubleshoot';

    public const KOLOM_NOMOR = 'trouble_id';

    public const AWALAN = 'TRB';

    public const MARGIN = '26.8mm 0 25.4mm';

    protected $table = 'd_troubleshoot_report';
}
