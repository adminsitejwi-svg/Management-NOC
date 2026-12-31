<?php

namespace App\Services\Toko;

/** Membaca titik koordinat [lat, lng] dari teks atau link Google Maps, termasuk link pendek. Aturannya sama dengan portal dev.jwi.id. */
class TitikLokasi
{
    /** Angka "lat, lng" di wilayah Indonesia; link dan teks lain ditolak (isian form). */
    public static function dariAngka(string $teks): ?array
    {
        return preg_match('/^\s*-?\d{1,2}\.\d+(?:\s*,\s*|\s+)\d{2,3}\.\d+\s*$/', $teks) ? self::dariTeks($teks) : null;
    }

    public static function dariTeks(string $teks): ?array
    {
        // !3d..!4d.. = titik tempatnya. "@lat,lng" hanya posisi tengah layar (bisa meleset ratusan meter), jadi diabaikan.
        if (! preg_match('/!3d(-?\d{1,2}\.\d{3,})!4d(\d{2,3}\.\d{3,})/', $teks, $m)) {
            $teks = (string) preg_replace('/@-?\d+\.\d+,-?\d+\.\d+/', '', $teks);
            if (! preg_match('/(?<![\d.])(-?\d{1,2}\.\d{3,})(?:\s*(?:,|%2C)\s*(?:\+|%20)?|\s+)(\d{2,3}\.\d{3,})/i', $teks, $m)) {
                return self::dariDerajat($teks);
            }
        }

        return self::diIndonesia((float) $m[1], (float) $m[2]);
    }

    /** Bentuk derajat dari Google Maps: 7°52'48.6"S 111°27'41.8"E, juga yang tertulis di dalam link. */
    private static function dariDerajat(string $teks): ?array
    {
        $satu = '(\d{1,3})°\s*(\d{1,2})[\'’′]\s*(\d{1,2}(?:\.\d+)?)["”″]\s*';
        if (! preg_match("/{$satu}([NS])[\s,+]*{$satu}E/u", mb_scrub(rawurldecode($teks)), $m)) {
            return null;
        }
        $lat = $m[1] + $m[2] / 60 + $m[3] / 3600;

        return self::diIndonesia($m[4] === 'S' ? -$lat : $lat, $m[5] + $m[6] / 60 + $m[7] / 3600);
    }

    private static function diIndonesia(float $lat, float $lng): ?array
    {
        [$lat, $lng] = [round($lat, 7), round($lng, 7)];

        // Batas Indonesia, supaya angka yang salah ketik atau tertukar tidak ikut tersimpan.
        return $lat >= -11.5 && $lat <= 6.5 && $lng >= 94 && $lng <= 142 ? [$lat, $lng] : null;
    }

    /**
     * Banyak teks sekaligus (impor); link pendek dibuka bersamaan, paling lama $detik.
     *
     * @param  array<int, string>  $daftar
     * @return array<int, array{float, float}|null> kuncinya sama dengan $daftar
     */
    public static function cariBanyak(array $daftar, int $detik = 25): array
    {
        $hasil = array_map(self::dariTeks(...), $daftar);
        $link = [];
        foreach ($daftar as $k => $teks) {
            // Hanya link pendek Google Maps yang boleh dibuka server.
            if ($hasil[$k] === null && preg_match('~https://(?:maps\.app\.goo\.gl|goo\.gl/maps)/[\w-]+~', $teks, $m)) {
                $link[$m[0]][] = $k;
            }
        }
        foreach ($link ? static::tujuan(array_keys($link), $detik) : [] as $url => $tujuan) {
            foreach ($link[$url] as $k) {
                $hasil[$k] = self::dariTeks($tujuan);
            }
        }

        return $hasil;
    }

    /** @return array<string, string> link pendek => alamat tujuannya */
    protected static function tujuan(array $daftar, int $detik): array
    {
        $selesai = microtime(true) + $detik;
        $multi = curl_multi_init();
        curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, 10);
        $semua = [];
        foreach ($daftar as $url) {
            $semua[$url] = curl_init($url);
            curl_setopt_array($semua[$url], [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => $detik, CURLOPT_TIMEOUT => $detik]);
            curl_multi_add_handle($multi, $semua[$url]);
        }
        do {
            curl_multi_exec($multi, $jalan);
            if ($jalan) {
                curl_multi_select($multi, 0.5);
            }
        } while ($jalan && microtime(true) < $selesai);

        return array_map(fn ($c) => (string) curl_getinfo($c, CURLINFO_REDIRECT_URL), $semua);
    }
}
