<?php

namespace App\Models;

class SurveyReport extends LaporanTeknis
{
    public const NAMA = 'Survey Report';

    public const RUTE = 'survei';

    public const KOLOM_NOMOR = 'survey_id';

    public const AWALAN = 'SVR';

    public const MARGIN = '25.4mm 0';

    protected $table = 'd_survey_report';

    protected $casts = ['rekomendasi' => 'array', 'lampiran' => 'array'];
}
