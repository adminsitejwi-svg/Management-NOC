<?php

namespace App\Services;

/** Pengurai daftar alamat e-mail: dipisah koma, titik koma, baris baru, atau spasi; "Nama <a@b.com>" juga diterima. */
class DaftarEmail
{
    /** @return array{valid: list<string>, salah: list<string>} */
    public static function urai(?string $teks): array
    {
        // Spasi tak terlihat hasil salin-tempel
        $teks = preg_replace('/[\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', ' ', (string) $teks) ?? '';
        $hasil = ['valid' => [], 'salah' => []];

        foreach (preg_split('/[,;\r\n]+/', $teks) as $bagian) {
            $bagian = preg_match('/<([^>]+)>/', $bagian, $m) ? $m[1] : $bagian;
            foreach (preg_split('/\s+/', trim($bagian, " \t\"'"), -1, PREG_SPLIT_NO_EMPTY) as $alamat) {
                filter_var($alamat, FILTER_VALIDATE_EMAIL) ? $hasil['valid'][] = strtolower($alamat) : $hasil['salah'][] = $alamat;
            }
        }
        $hasil['valid'] = array_values(array_unique($hasil['valid']));

        return $hasil;
    }
}
