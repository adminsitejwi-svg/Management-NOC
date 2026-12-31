<?php

namespace App\Services;

/**
 * Angka CONTOH untuk dashboard, supaya tampilannya bisa dinilai sebelum modul aslinya ada.
 * Nanti ganti isi setiap kunci dengan data asli; bentuk datanya sudah sesuai dengan view.
 */
class ContohDashboard
{
    /** @return array<string, mixed> */
    public function data(): array
    {
        return [
            'ringkasan' => [
                ['ikon' => 'orang', 'nilai' => '1.284', 'nama' => 'Pelanggan aktif'],
            ],
        ];
    }
}
