<?php

namespace App\Http\Controllers;

use App\Models\SurveyReport;

/** Survey Report, sama dengan halaman SurveyReport di portal dev.jwi.id. */
class SurveyReportController extends LaporanTeknisController
{
    protected const MODEL = SurveyReport::class;

    protected const BANYAK_BARIS = ['alamat', 'catatan', 'resume'];

    protected function isian(): array
    {
        $isian = parent::isian();
        $isian['nama_pelanggan'][0] = __('Nama Calon Pelanggan');
        $isian['jenis_layanan'][0] = $isian['jenis_layanan_lain'][0] = __('Jenis Survey');

        return $isian + [
            'telepon' => [__('Telepon/HP'), self::TELEPON],
            'rek_internal' => [__('Sisi Internal/Teknisi'), ['nullable', 'array', 'max:50']],
            'rek_internal.*' => [__('Sisi Internal/Teknisi'), ['nullable', 'string', 'max:1000']],
            'rek_klien' => [__('Sisi Klien'), ['nullable', 'array', 'max:50']],
            'rek_klien.*' => [__('Sisi Klien'), ['nullable', 'string', 'max:1000']],
            'resume' => [__('Resume/Rekomendasi'), ['nullable', 'string', 'max:15000']],
            'pelaksana' => [__('Nama Pelaksana'), ['nullable', 'string', 'max:255']],
        ];
    }

    /** Dua kolom tabel digabung per baris; baris kosong dibuang. */
    protected function olah(array $isi): array
    {
        [$internal, $klien] = [$isi['rek_internal'] ?? [], $isi['rek_klien'] ?? []];
        $rekomendasi = [];
        foreach (array_keys($internal + $klien) as $i) {
            $pasangan = [$this->rapi($internal[$i] ?? ''), $this->rapi($klien[$i] ?? '')];
            if ($pasangan !== ['', '']) {
                $rekomendasi[] = $pasangan;
            }
        }
        unset($isi['rek_internal'], $isi['rek_klien']);

        return ['rekomendasi' => $rekomendasi ?: null] + $isi;
    }
}
