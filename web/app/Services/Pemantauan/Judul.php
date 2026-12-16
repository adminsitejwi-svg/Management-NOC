<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/**
 * Judul & Sub Judul tiap PT. Satu tabel untuk semua tingkat: parent_id NULL = Judul,
 * selain itu Sub Judul (kedalamannya tidak dibatasi).
 */
class Judul
{
    public const TABEL = 'md_device_judul';

    /** Halaman PT: slug di alamat => nama. Slug juga disimpan di database. */
    public const PT = [
        'juragan-wifi-indonesia' => 'PT Juragan Wifi Indonesia',
        'genezis-mitra-technology' => 'PT Genezis Mitra Technology',
        'norlec-telekomunikasi-indonesia' => 'PT Norlec Telekomunikasi Indonesia',
    ];

    /**
     * Judul + semua sub judul, urut seperti pohon (induk lalu anak-anaknya, urut nama).
     *
     * @return array<int, array{id: int, parent_id: int|null, nama: string, jalur: string, leluhur: list<int>, punyaAnak: bool}>
     */
    public static function pohon(string $pt): array
    {
        $anak = [];
        foreach (DB::table(self::TABEL)->where('pt', $pt)->get() as $j) {
            $anak[(int) $j->parent_id][] = $j;
        }
        foreach ($anak as &$daftar) {
            usort($daftar, fn ($a, $b) => strnatcasecmp($a->nama, $b->nama));
        }
        unset($daftar);

        $hasil = [];
        $telusur = function (int $induk, string $jalur, array $leluhur) use (&$telusur, &$hasil, $anak): void {
            foreach ($anak[$induk] ?? [] as $j) {
                $id = (int) $j->id;
                $hasil[$id] = [
                    'id' => $id,
                    'parent_id' => $j->parent_id === null ? null : (int) $j->parent_id,
                    'nama' => $j->nama,
                    'jalur' => $jalur.$j->nama,
                    'leluhur' => $leluhur,
                    'punyaAnak' => isset($anak[$id]),
                ];
                $telusur($id, $jalur.$j->nama.' › ', [...$leluhur, $id]);
            }
        };
        $telusur(0, '', []);

        return $hasil;
    }

    /** @return array<string, array<int, array>> slug PT => pohon() */
    public static function semuaPohon(): array
    {
        return collect(self::PT)->map(fn ($nama, $slug) => self::pohon($slug))->all();
    }
}
