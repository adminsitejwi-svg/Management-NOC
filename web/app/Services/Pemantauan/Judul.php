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
        return self::susun(DB::table(self::TABEL)->where('pt', $pt)->get());
    }

    /** Susun baris judul (id, parent_id, nama) dari tabel mana pun menjadi pohon(). */
    public static function susun(iterable $baris): array
    {
        $anak = [];
        foreach ($baris as $j) {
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

    /** Pesan kesalahan bila judul tidak boleh disimpan; $id kosong = judul baru. */
    public static function periksa(array $pohon, string $nama, int $induk, ?int $id): ?string
    {
        if ($nama === '') {
            return __('Nama judul wajib diisi.');
        }
        if (mb_strlen($nama) > 150) {
            return __('Nama judul maksimal 150 karakter.');
        }
        if ($induk && ! isset($pohon[$induk])) {
            return __('Induk judul tidak ditemukan.');
        }
        if ($id && $induk && ($induk === $id || in_array($id, $pohon[$induk]['leluhur'], true))) {
            return __('Judul tidak bisa dipindah ke dirinya sendiri atau ke sub judul di bawahnya.');
        }
        foreach ($pohon as $j) {
            if ($j['id'] !== $id && (int) $j['parent_id'] === $induk && mb_strtolower($j['nama']) === mb_strtolower($nama)) {
                return __('":nama" sudah ada di tempat yang sama.', ['nama' => $nama]);
            }
        }

        return null;
    }

    /** @return array<string, array<int, array>> slug PT => pohon() */
    public static function semuaPohon(): array
    {
        return collect(self::PT)->map(fn ($nama, $slug) => self::pohon($slug))->all();
    }
}
