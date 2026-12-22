<?php

namespace App\Services\Dude;

use UnexpectedValueException;

/** Pembaca format biner "M2" milik MikroTik, isi kolom obj di dude.db: deretan [kunci 3 byte][jenis 1 byte][nilai]. */
class M2
{
    /** @return array<int, mixed> kunci => nilai (bool, int, string, atau daftar) */
    public static function urai(string $b): array
    {
        $n = strlen($b);
        if (! str_starts_with($b, 'M2')) {
            throw new UnexpectedValueException('Objek The Dude tidak dikenali.');
        }
        $hasil = [];
        for ($p = 2; $p + 4 <= $n;) {
            $kepala = unpack('V', $b, $p)[1];
            $p += 4;
            $kunci = $kepala & 0xFFFFFF;
            $jenis = $kepala >> 24;
            $pendek = $jenis & 1;
            if ($jenis & 0x80) {
                $jumlah = unpack('v', self::potong($b, $p, 2))[1];
                $p += 2;
                $daftar = [];
                while ($jumlah-- > 0) {
                    $daftar[] = self::nilai($b, $p, $jenis & 0x78, 0, true);
                }
                $hasil[$kunci] = $daftar;
            } else {
                $hasil[$kunci] = self::nilai($b, $p, $jenis & 0x78, $pendek, false);
            }
        }

        return $hasil;
    }

    private static function nilai(string $b, int &$p, int $jenis, int $pendek, bool $daftar): mixed
    {
        switch ($jenis) {
            case 0x00:
                return $daftar ? self::potong($b, $p, 1, true) !== "\0" : $pendek === 1;
            case 0x08:
                return $pendek ? ord(self::potong($b, $p, 1, true)) : unpack('V', self::potong($b, $p, 4, true))[1];
            case 0x10:
                return unpack('P', self::potong($b, $p, 8, true))[1];
            case 0x18:
                return self::potong($b, $p, 16, true);
            case 0x20: // teks
            case 0x28: // objek di dalam objek, dibiarkan mentah
            case 0x30: // biner
                $l = $pendek ? ord(self::potong($b, $p, 1, true)) : unpack('v', self::potong($b, $p, 2, true))[1];

                return self::potong($b, $p, $l, true);
        }
        throw new UnexpectedValueException(sprintf('Jenis nilai 0x%02x tidak dikenali.', $jenis));
    }

    private static function potong(string $b, int &$p, int $panjang, bool $maju = false): string
    {
        if ($p + $panjang > strlen($b)) {
            throw new UnexpectedValueException('Objek The Dude terpotong.');
        }
        $isi = substr($b, $p, $panjang);
        if ($maju) {
            $p += $panjang;
        }

        return $isi;
    }
}
