<?php

namespace App\Http\Controllers;

use App\Models\PreventiveMaintenance;

/** Preventive Maintenance, sama dengan halaman PreventiveMaintenance di portal dev.jwi.id. */
class PreventiveMaintenanceController extends LaporanTeknisController
{
    protected const MODEL = PreventiveMaintenance::class;

    protected const BANYAK_BARIS = ['alamat', 'catatan', 'resume'];

    protected const SARAN = ['pelaksana', 'layanan', 'nama_perangkat', 'type_perangkat', 'dibuat_oleh', 'diketahui_oleh'];

    protected function isian(): array
    {
        return parent::isian() + [
            'telepon' => [__('Telepon/HP'), self::TELEPON],
            'pelaksana' => [__('Pelaksana'), ['required', 'string', 'max:255']],
            'nama_perangkat' => [__('Nama Perangkat'), ['nullable', 'string', 'max:150']],
            'mac_address' => ['Mac Address', ['nullable', 'string', 'max:50']],
            'type_perangkat' => ['Type', ['nullable', 'string', 'max:150']],
            'tx' => ['Tx', ['nullable', 'string', 'max:50']],
            'rx' => ['Rx', ['nullable', 'string', 'max:50']],
            'resume' => [__('Isi Resume'), ['nullable', 'string', 'max:15000']],
            'dibuat_oleh' => [__('Dibuat Oleh (Teknis)'), ['nullable', 'string', 'max:150']],
            'diketahui_oleh' => [__('Diketahui Oleh'), ['nullable', 'string', 'max:150']],
        ];
    }

    protected function olah(array $isi): array
    {
        $isi['mac_address'] = isset($isi['mac_address']) ? mb_strtoupper($isi['mac_address']) : null;

        return $isi;
    }
}
