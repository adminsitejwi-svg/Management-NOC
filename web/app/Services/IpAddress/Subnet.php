<?php

namespace App\Services\IpAddress;

/** Hitungan subnet IPv4 dan IPv6 dalam bentuk "103.10.20.0/29"; aturannya sama dengan Data IP Public di portal. */
class Subnet
{
    /** Bentuk rapi, atau null kalau bukan IP/prefix. */
    public static function rapikan(string $teks): ?string
    {
        if (! preg_match('#^([0-9a-f:.]+)/(\d{1,3})$#', strtolower(str_replace(' ', '', $teks)), $m) || ! filter_var($m[1], FILTER_VALIDATE_IP)) {
            return null;
        }

        return (int) $m[2] <= strlen(inet_pton($m[1])) * 8 ? $m[1].'/'.(int) $m[2] : null;
    }

    /** @return array{jumlah: int|string|null, awal: ?string, akhir: ?string} IPv6: jumlahnya "2^80", tanpa awal dan akhir */
    public static function info(string $subnet): array
    {
        $rapi = self::rapikan($subnet);
        if ($rapi === null) {
            return ['jumlah' => null, 'awal' => null, 'akhir' => null];
        }
        [$ip, $prefix] = explode('/', $rapi);
        if (str_contains($ip, ':')) {
            return ['jumlah' => '2^'.(128 - (int) $prefix), 'awal' => null, 'akhir' => null];
        }
        $jumlah = 2 ** (32 - (int) $prefix);
        $awal = intdiv(ip2long($ip), $jumlah) * $jumlah;

        return ['jumlah' => $jumlah, 'awal' => long2ip($awal), 'akhir' => long2ip($awal + $jumlah - 1)];
    }

    public static function memuat(string $subnet, string $ip): bool
    {
        [$dasar, $prefix] = explode('/', self::rapikan($subnet) ?? '/');
        $a = (string) @inet_pton($ip);
        $b = (string) @inet_pton($dasar);
        if ($a === '' || strlen($a) !== strlen($b)) {
            return false;
        }
        $bit = fn (string $s) => substr(implode('', array_map(fn ($h) => sprintf('%08b', $h), unpack('C*', $s))), 0, (int) $prefix);

        return $bit($a) === $bit($b);
    }

    /** 'network' atau 'broadcast' kalau IP itu tidak bisa dipakai perangkat (IPv4 sampai /30). */
    public static function khusus(string $subnet, string $ip): ?string
    {
        $info = self::info($subnet);
        if ($info['awal'] === null || $info['jumlah'] < 4) {
            return null;
        }

        return [$info['awal'] => 'network', $info['akhir'] => 'broadcast'][$ip] ?? null;
    }

    /** 10.61.0.5/16 dan 10.61.0.0/16 adalah subnet yang sama. */
    public static function sama(string $a, string $b): bool
    {
        return strstr($a, '/') === strstr($b, '/') && self::memuat($a, strstr($b, '/', true));
    }

    /** Kunci urut alamat IP: 10.0.0.2 sebelum 10.0.0.10, IPv4 sebelum IPv6. */
    public static function urutan(string $ip): string
    {
        $b = (string) @inet_pton($ip);

        return strlen($b).bin2hex($b);
    }
}
