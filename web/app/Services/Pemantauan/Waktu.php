<?php

namespace App\Services\Pemantauan;

use DateTimeImmutable;
use DateTimeZone;

/** Semua waktu pemantauan dicatat dalam WIB, supaya "per hari" dan "per jam" sesuai jam dinding tim NOC. */
class Waktu
{
    private static ?DateTimeZone $wib = null;

    private static function zona(): DateTimeZone
    {
        return self::$wib ??= new DateTimeZone('Asia/Jakarta');
    }

    /** Sama dengan date(), tetapi selalu WIB. */
    public static function format(string $bentuk, ?int $detik = null): string
    {
        return (new DateTimeImmutable('@'.($detik ?? time())))->setTimezone(self::zona())->format($bentuk);
    }

    /** Sama dengan strtotime(), tetapi tulisannya dibaca sebagai WIB. */
    public static function detik(string $teks): int|false
    {
        try {
            return (new DateTimeImmutable($teks, self::zona()))->getTimestamp();
        } catch (\Exception) {
            return false;
        }
    }
}
