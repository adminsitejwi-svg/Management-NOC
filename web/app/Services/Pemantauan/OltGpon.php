<?php

namespace App\Services\Pemantauan;

/**
 * Perintah (hanya membaca) dan pengurai teks layar OLT ZTE ZXA10 C600. Tidak menyentuh jaringan; SSH-nya di OltSsh.
 */
class OltGpon
{
    /** Port PON valid, mis. 1/1/1 (shelf/slot/pon). */
    public static function portValid(string $port): bool
    {
        return (bool) preg_match('#^\d{1,3}/\d{1,3}/\d{1,3}$#D', $port);
    }

    /** ONU valid, mis. 1/1/1:30. */
    public static function onuValid(string $onu): bool
    {
        return (bool) preg_match('#^\d{1,3}/\d{1,3}/\d{1,3}:\d{1,4}$#D', $onu);
    }

    // ---- Perintah (port/onu sudah divalidasi pemanggil) ----

    public static function cmdRxPower(string $port): string
    {
        return 'show pon power onu-rx gpon_olt-' . $port;
    }

    public static function cmdDetail(string $onu): string
    {
        return 'show gpon onu detail-info gpon_onu-' . $onu;
    }

    public static function cmdAttenuation(string $onu): string
    {
        return 'show pon power attenuation gpon_onu-' . $onu;
    }

    public static function cmdIpHost(string $onu): string
    {
        return 'show gpon remote-onu ip-host gpon_onu-' . $onu;
    }

    /** Perintah untuk mendeteksi daftar PON port (ONU yang terdaftar/online di seluruh OLT). */
    public static function cmdPorts(): string
    {
        return 'show gpon onu state';
    }

    /**
     * Ambil daftar PON port unik (shelf/slot/pon) dari output yang mengandung token
     * gpon_onu-x/y/z atau gpon_olt-x/y/z. Diurutkan natural.
     *
     * @return list<string> mis. ['1/1/1','1/1/2']
     */
    public static function parsePorts(string $teks): array
    {
        preg_match_all('#gpon[-_](?:onu|olt)[-_](\d{1,3}/\d{1,3}/\d{1,3})#i', $teks, $m);
        // ZTE C600 "show gpon onu state": baris diawali OnuIndex tanpa awalan, mis. "1/1/1:12   enable ..."
        preg_match_all('#^\s*(\d{1,3}/\d{1,3}/\d{1,3}):\d{1,4}\s#m', $teks, $m2);
        $unik = array_values(array_unique(array_merge($m[1] ?? [], $m2[1] ?? [])));
        usort($unik, static function ($a, $b) {
            $pa = array_map('intval', explode('/', $a));
            $pb = array_map('intval', explode('/', $b));

            return ($pa[0] <=> $pb[0]) ?: (($pa[1] <=> $pb[1]) ?: ($pa[2] <=> $pb[2]));
        });

        return $unik;
    }

    /**
     * Daftar Rx power per ONU dari "show pon power onu-rx".
     *
     * @return list<array{onu: int, rx: float|null, teks: string}> urut nomor ONU
     */
    public static function parseRxPower(string $teks): array
    {
        $hasil = [];
        // Tiap baris: gpon_onu-<port>:<id> lalu nilai (mis. -18.602(dbm) atau N/A)
        if (preg_match_all('#gpon_onu-\d{1,3}/\d{1,3}/\d{1,3}:(\d{1,4})\s+(\S+)#i', $teks, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $nilai = preg_replace('/\(dbm\)\s*$/i', '', trim($row[2])); // buang satuan (dbm)
                $rx    = is_numeric($nilai) ? (float) $nilai : null;
                $hasil[(int) $row[1]] = ['onu' => (int) $row[1], 'rx' => $rx, 'teks' => $nilai];
            }
        }
        ksort($hasil);

        return array_values($hasil);
    }

    /**
     * Info modem satu ONU dari "show gpon onu detail-info".
     *
     * @return array<string, string> label => nilai (yang ditemukan saja)
     */
    public static function parseDetail(string $teks): array
    {
        // Label yang ditampilkan (label CLI => kunci ringkas)
        $peta = [
            'name'                => 'name',
            'type'                => 'type',
            'serial number'       => 'sn',
            'admin state'         => 'admin',
            'phase state'         => 'phase',
            'config state'        => 'config',
            'authentication mode' => 'auth',
            'onu distance'        => 'distance',
            'online duration'     => 'online',
            'description'         => 'description',
            'onu status'          => 'status',
        ];

        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $teks) as $baris) {
            if (! preg_match('/^\s*([A-Za-z0-9 +\/]+?)\s*:\s*(.*)$/', $baris, $m)) {
                continue;
            }
            $label = strtolower(trim($m[1]));
            if (isset($peta[$label]) && ! isset($out[$peta[$label]])) {
                $out[$peta[$label]] = trim($m[2]);
            }
        }

        return $out;
    }

    /**
     * Redaman (attenuation) up/down satu ONU dari "show pon power attenuation".
     *
     * @return array{up: ?array, down: ?array} tiap arah: olt, onu, atten (string dBm/dB) atau null
     */
    public static function parseAttenuation(string $teks): array
    {
        $hasil = ['up' => null, 'down' => null];

        // up:   OLT Rx , ONU Tx , attenuation(dB)
        if (preg_match('/\bup\b\s+Rx\s*:\s*(-?\d+(?:\.\d+)?)\(dbm\)\s+Tx\s*:\s*(-?\d+(?:\.\d+)?)\(dbm\)\s+(-?\d+(?:\.\d+)?)\(dB\)/i', $teks, $m)) {
            $hasil['up'] = ['olt_rx' => (float) $m[1], 'onu_tx' => (float) $m[2], 'atten' => (float) $m[3]];
        }
        // down: OLT Tx , ONU Rx , attenuation(dB)
        if (preg_match('/\bdown\b\s+Tx\s*:\s*(-?\d+(?:\.\d+)?)\(dbm\)\s+Rx\s*:\s*(-?\d+(?:\.\d+)?)\(dbm\)\s+(-?\d+(?:\.\d+)?)\(dB\)/i', $teks, $m)) {
            $hasil['down'] = ['olt_tx' => (float) $m[1], 'onu_rx' => (float) $m[2], 'atten' => (float) $m[3]];
        }

        return $hasil;
    }

    /**
     * IP Management ONT dari "show gpon remote-onu ip-host".
     * Mengambil IP aktif (Current ...) sebagai yang terpakai, plus MAC & DHCP.
     *
     * @return array<string, string> kunci ringkas => nilai (yang ditemukan saja)
     */
    public static function parseIpHost(string $teks): array
    {
        $peta = [
            'mac address'         => 'mac',
            'current ip address'  => 'ip',
            'current mask'        => 'mask',
            'current gateway'     => 'gateway',
            'current primary dns' => 'dns1',
            'current second dns'  => 'dns2',
            'dhcp enable'         => 'dhcp',
            'ip addres'           => 'cfg_ip',   // IP statis terkonfigurasi (sering 0.0.0.0)
            'ip address'          => 'cfg_ip',
        ];

        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $teks) as $baris) {
            if (! preg_match('/^\s*([A-Za-z0-9 +\/]+?)\s*:\s*(.*)$/', $baris, $m)) {
                continue;
            }
            $label = strtolower(trim($m[1]));
            if (isset($peta[$label]) && ! isset($out[$peta[$label]])) {
                $out[$peta[$label]] = trim($m[2]);
            }
        }

        return $out;
    }

    /** ONT dianggap sudah terkoneksi (dapat IP management) bila Current IP address valid & bukan 0.0.0.0. */
    public static function ipHostTerkoneksi(array $ipHost): bool
    {
        $ip = $ipHost['ip'] ?? '';

        return $ip !== '' && $ip !== '0.0.0.0' && filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    /** Golongan redaman dari Rx power (dBm). Batasnya sama dengan Olt::ringkasPon(). */
    public static function mutu(?float $rx): string
    {
        return match (true) {
            $rx === null => 'na',
            $rx >= -8.0 => 'kuat',
            $rx >= -25.0 => 'normal',
            $rx >= -28.0 => 'lemah',
            default => 'sangat',
        };
    }
}
