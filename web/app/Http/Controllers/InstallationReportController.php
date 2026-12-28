<?php

namespace App\Http\Controllers;

use App\Models\InstallationReport;

/** Installation Report, sama dengan halaman InstallationReport di portal dev.jwi.id. */
class InstallationReportController extends LaporanTeknisController
{
    protected const MODEL = InstallationReport::class;

    protected const SARAN = ['layanan', 'pelaksana', 'nama_perangkat', 'dibuat_oleh', 'diketahui_oleh'];

    protected function isian(): array
    {
        return parent::isian() + [
            'pic_hp' => ['PIC/HP', ['nullable', 'string', 'max:150']],
            'pelaksana' => [__('Pelaksana'), ['required', 'string', 'max:255']],
            'nama_perangkat' => [__('Nama Perangkat'), ['nullable', 'string', 'max:150']],
            'dibuat_oleh' => [__('Dibuat Oleh (Teknis)'), ['nullable', 'string', 'max:150']],
            'diketahui_oleh' => [__('Diketahui Oleh'), ['nullable', 'string', 'max:150']],
        ];
    }
}
