<?php

namespace App\Http\Controllers;

use App\Models\TroubleshootReport;

/** Troubleshoot Report, sama dengan halaman TroubleshootReport di portal dev.jwi.id. */
class TroubleshootReportController extends LaporanTeknisController
{
    protected const MODEL = TroubleshootReport::class;

    protected const BANYAK_BARIS = ['alamat', 'catatan', 'trouble', 'action', 'resume'];

    protected const SARAN = ['pelaksana', 'dibuat_oleh', 'diketahui_oleh'];

    protected const RINGKAS = 'trouble';

    protected function isian(): array
    {
        $isian = parent::isian();
        unset($isian['layanan']); // tidak ada di form ini

        return $isian + [
            'telepon' => [__('Telepon/HP'), self::TELEPON],
            'pelaksana' => [__('Pelaksana'), ['required', 'string', 'max:255']],
            'trouble' => ['Trouble', ['required', 'string', 'max:15000']],
            'action' => ['Action', ['required', 'string', 'max:15000']],
            'resume' => [__('Poin Resume'), ['nullable', 'string', 'max:15000']],
            'dibuat_oleh' => [__('Dibuat Oleh (Teknis)'), ['nullable', 'string', 'max:150']],
            'diketahui_oleh' => [__('Diketahui Oleh'), ['nullable', 'string', 'max:150']],
        ];
    }
}
