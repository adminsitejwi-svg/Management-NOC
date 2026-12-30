<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Angka CONTOH untuk dashboard, supaya tampilannya bisa dinilai sebelum modul aslinya ada.
 * Nanti ganti isi setiap kunci dengan data asli; bentuk datanya sudah sesuai dengan view.
 */
class ContohDashboard
{
    /** @return array<string, mixed> */
    public function data(): array
    {
        $jam = CarbonImmutable::now('Asia/Jakarta')->startOfHour();

        return [
            'ringkasan' => [
                ['ikon' => 'orang', 'nilai' => '1.284', 'nama' => 'Pelanggan aktif'],
                ['ikon' => 'tiket', 'nilai' => '8', 'nama' => 'Tiket hari ini'],
            ],
            'statusTiket' => ['selesai' => 24, 'proses' => 9, 'menunggu' => 6, 'kritis' => 3],
            'peta' => collect(range(6, 0))->map(fn ($h) => [
                'hari' => $jam->subDays($h)->translatedFormat('D j'),
                'jam' => collect(range(0, 23))->map(fn ($j) => $h === 0 && $j > $jam->hour
                    ? null : [0, 0, 0, 1, 0, 0, 2, 0, 0, 0, 1, 0, 0, 5, 0, 0, 0][($h * 24 + $j * 7) % 17])->all(),
            ])->all(),
            'wilayah' => [
                'label' => ['Bekasi', 'Depok', 'Bandung', 'Bogor', 'Tangerang', 'Jakarta', 'Karawang', 'Cikarang'],
                'kini' => [44, 41, 38, 27, 19, 13, 11, 7],
            ],
        ];
    }
}
