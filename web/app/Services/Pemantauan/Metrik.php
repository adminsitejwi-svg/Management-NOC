<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/** Ping ICMP (latency, packet loss) + CPU & RAM lewat SNMP; satu baris di d_device_nms_metric tiap polling. */
class Metrik
{
    /** Riwayat metrik disimpan sekian hari. */
    public const RETENSI_HARI = 30;

    /** HOST-RESOURCES-MIB (MikroTik, Linux, Windows, banyak switch/OLT). */
    private const OID_HR_CPU     = ['load' => '1.3.6.1.2.1.25.3.3.1.2'];                  // hrProcessorLoad
    private const OID_HR_STORAGE = [
        'type' => '1.3.6.1.2.1.25.2.3.1.2', // hrStorageType
        'unit' => '1.3.6.1.2.1.25.2.3.1.4', // hrStorageAllocationUnits
        'size' => '1.3.6.1.2.1.25.2.3.1.5', // hrStorageSize
        'used' => '1.3.6.1.2.1.25.2.3.1.6', // hrStorageUsed
    ];
    private const HR_RAM = '1.3.6.1.2.1.25.2.1.2'; // hrStorageRam

    /** Cisco: cpmCPUTotal5minRev + ciscoMemoryPoolUsed/Free. */
    private const OID_CISCO_CPU = ['load' => '1.3.6.1.4.1.9.9.109.1.1.1.1.8'];
    private const OID_CISCO_MEM = ['used' => '1.3.6.1.4.1.9.9.48.1.1.1.5', 'free' => '1.3.6.1.4.1.9.9.48.1.1.1.6'];

    /** Juniper: jnxOperatingCPU / jnxOperatingBuffer (persen per komponen, diambil yang terbesar). */
    private const OID_JUNIPER = ['cpu' => '1.3.6.1.4.1.2636.3.1.13.1.8', 'mem' => '1.3.6.1.4.1.2636.3.1.13.1.11'];

    /** Server bisa menjalankan perintah ping (exec aktif). */
    public static function bisaPing(): bool
    {
        static $bisa = null;
        if ($bisa === null) {
            $mati = array_map('trim', explode(',', (string) ini_get('disable_functions')));
            $bisa = function_exists('exec') && ! in_array('exec', $mati, true);
        }

        return $bisa;
    }

    /**
     * Ping ICMP dari server (Windows / Linux).
     *
     * @return array{ok: bool, ms: float|null, loss: float|null}|null null = ping tidak bisa dijalankan
     */
    public static function ping(string $ip, int $jumlah = 3): ?array
    {
        if (! self::bisaPing() || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        $win = DIRECTORY_SEPARATOR === '\\';
        $v6  = str_contains($ip, ':');
        $cmd = $win
            ? 'ping ' . ($v6 ? '-6 ' : '') . '-n ' . $jumlah . ' -w 1000 ' . escapeshellarg($ip)
            : ($v6 ? 'ping -6' : 'ping') . ' -c ' . $jumlah . ' -i 0.2 -W 1 ' . escapeshellarg($ip);

        $out  = [];
        $kode = 1;
        @exec($cmd . ' 2>&1', $out, $kode);
        $teks = implode("\n", $out);
        if ($teks === '' || preg_match('/not (recognized|found)|tidak dikenali|permission denied|operation not permitted/i', $teks)) {
            return null; // perintah ping tidak tersedia / tidak diizinkan
        }

        // waktu tiap balasan: "time=12ms", "time<1ms", "waktu=12ms", "time=12.3 ms"
        preg_match_all('/(?:time|waktu)\s*([=<])\s*([\d.,]+)\s*ms/i', $teks, $m, PREG_SET_ORDER);
        $waktu = array_map(static fn ($x) => $x[1] === '<' ? 0.5 : (float) str_replace(',', '.', $x[2]), $m);
        $balas = count($waktu);

        // persen loss dari ringkasan ping kalau ada, kalau tidak dihitung dari jumlah balasan.
        // Tanpa balasan "time=" = 100% (Windows menghitung "Destination host unreachable" sebagai balasan).
        if ($balas === 0) {
            $loss = 100.0;
        } elseif (preg_match('/([\d.]+)%\s*(?:packet\s*)?(?:loss|hilang)/i', $teks, $l)) {
            $loss = (float) $l[1];
        } else {
            $loss = round((1 - min($balas, $jumlah) / $jumlah) * 100, 2);
        }

        return [
            'ok'   => $balas > 0,
            'ms'   => $balas ? round(array_sum($waktu) / $balas, 2) : null,
            'loss' => max(0.0, min(100.0, $loss)),
        ];
    }

    /** Rata-rata angka valid (0-100) dari hasil walk; null kalau kosong. */
    private static function rataPersen(array $nilai, bool $maks = false): ?float
    {
        $angka = [];
        foreach ($nilai as $v) {
            if (is_numeric($v)) {
                $angka[] = max(0.0, min(100.0, (float) $v));
            }
        }
        if (! $angka) {
            return null;
        }

        return round($maks ? max($angka) : array_sum($angka) / count($angka), 2);
    }

    /**
     * Ambil CPU & RAM lewat SNMP: HOST-RESOURCES-MIB dulu, lalu MIB Cisco / Juniper sesuai vendor.
     *
     * @return array{cpu: float|null, mem: float|null, used: int|null, total: int|null}
     */
    public static function cpuRam(SnmpKlien $k, string $vendor = ''): array
    {
        $hasil = ['cpu' => null, 'mem' => null, 'used' => null, 'total' => null];

        $cpu = $k->walkTabel(self::OID_HR_CPU, 10, 256);
        if ($cpu['ok']) {
            $hasil['cpu'] = self::rataPersen($cpu['data']['load']);
        }

        $st = $k->walkTabel(self::OID_HR_STORAGE, 10, 256);
        if ($st['ok']) {
            foreach ($st['data']['type'] as $idx => $tipe) {
                if (trim((string) $tipe, '.') !== self::HR_RAM) {
                    continue;
                }
                $unit = (float) ($st['data']['unit'][$idx] ?? 0);
                $size = (float) ($st['data']['size'][$idx] ?? 0);
                $used = (float) ($st['data']['used'][$idx] ?? 0);
                if ($unit > 0 && $size > 0) {
                    $hasil['total'] = (int) round($size * $unit);
                    $hasil['used']  = (int) round($used * $unit);
                    $hasil['mem']   = round(min(100, $used / $size * 100), 2);
                    break;
                }
            }
        }

        $v = strtolower($vendor);
        if (($hasil['cpu'] === null || $hasil['mem'] === null) && str_contains($v, 'cisco')) {
            if ($hasil['cpu'] === null) {
                $c = $k->walkTabel(self::OID_CISCO_CPU, 10, 64);
                $hasil['cpu'] = $c['ok'] ? self::rataPersen($c['data']['load']) : null;
            }
            if ($hasil['mem'] === null) {
                $m = $k->walkTabel(self::OID_CISCO_MEM, 10, 64);
                $u = $m['ok'] ? reset($m['data']['used']) : false;
                $f = $m['ok'] ? reset($m['data']['free']) : false; // pool pertama = Processor
                if (is_numeric($u) && is_numeric($f) && ($u + $f) > 0) {
                    $hasil['used']  = (int) $u;
                    $hasil['total'] = (int) ($u + $f);
                    $hasil['mem']   = round($u / ($u + $f) * 100, 2);
                }
            }
        }
        if (($hasil['cpu'] === null || $hasil['mem'] === null) && str_contains($v, 'juniper')) {
            $j = $k->walkTabel(self::OID_JUNIPER, 10, 128);
            if ($j['ok']) {
                $hasil['cpu'] ??= self::rataPersen($j['data']['cpu'], true);
                $hasil['mem'] ??= self::rataPersen($j['data']['mem'], true);
            }
        }

        return $hasil;
    }

    /**
     * OID CPU & RAM satu perangkat untuk dibaca dengan satu SNMP GET (grafik per detik, App\Libraries\PerDetik).
     * Urutannya sama dengan cpuRam(): HOST-RESOURCES-MIB dulu, lalu MIB Cisco / Juniper sesuai vendor.
     * ram = size (ramUsed / ramSize), free (ramUsed / (ramUsed + ramFree)), persen (ram* langsung persen), null = tidak ada.
     *
     * @return array{oid: array<string, string>, cpu_maks: bool, ram: string|null}
     */
    public static function oidCpuRam(SnmpKlien $k, string $vendor = ''): array
    {
        $spek   = ['oid' => [], 'cpu_maks' => false, 'ram' => null];
        $tambah = static function (string $awal, string $kolom, array $baris, int $maks) use (&$spek): bool {
            foreach (array_slice(array_keys($baris), 0, $maks) as $n => $idx) {
                $spek['oid'][$awal . $n] = $kolom . '.' . $idx;
            }

            return $baris !== [];
        };

        $cpu    = $k->walkTabel(self::OID_HR_CPU, 10, 256);
        $adaCpu = $cpu['ok'] && $tambah('cpu', self::OID_HR_CPU['load'], array_filter($cpu['data']['load'], 'is_numeric'), 16);

        $st = $k->walkTabel(self::OID_HR_STORAGE, 10, 256);
        foreach ($st['ok'] ? $st['data']['type'] : [] as $idx => $tipe) {
            if (trim((string) $tipe, '.') === self::HR_RAM && (float) ($st['data']['size'][$idx] ?? 0) > 0) {
                $spek['oid']['ramUsed'] = self::OID_HR_STORAGE['used'] . '.' . $idx;
                $spek['oid']['ramSize'] = self::OID_HR_STORAGE['size'] . '.' . $idx;
                $spek['ram']            = 'size';
                break;
            }
        }

        $v = strtolower($vendor);
        if (str_contains($v, 'cisco')) {
            if (! $adaCpu) {
                $c = $k->walkTabel(self::OID_CISCO_CPU, 10, 64);
                $c['ok'] && $tambah('cpu', self::OID_CISCO_CPU['load'], $c['data']['load'], 16);
            }
            if ($spek['ram'] === null) {
                $m   = $k->walkTabel(self::OID_CISCO_MEM, 10, 64);
                $idx = $m['ok'] ? array_key_first($m['data']['used']) : null; // pool pertama = Processor
                if ($idx !== null && isset($m['data']['free'][$idx])) {
                    $spek['oid']['ramUsed'] = self::OID_CISCO_MEM['used'] . '.' . $idx;
                    $spek['oid']['ramFree'] = self::OID_CISCO_MEM['free'] . '.' . $idx;
                    $spek['ram']            = 'free';
                }
            }
        }
        if (str_contains($v, 'juniper') && (! $adaCpu || $spek['ram'] === null)) {
            $j = $k->walkTabel(self::OID_JUNIPER, 10, 128);
            if ($j['ok']) {
                // komponen dengan nilai terbesar saja (yang dipakai cpuRam), agar GET tetap kecil
                arsort($j['data']['cpu']);
                arsort($j['data']['mem']);
                if (! $adaCpu) {
                    $spek['cpu_maks'] = $tambah('cpu', self::OID_JUNIPER['cpu'], $j['data']['cpu'], 4);
                }
                if ($spek['ram'] === null && $tambah('ram', self::OID_JUNIPER['mem'], $j['data']['mem'], 4)) {
                    $spek['ram'] = 'persen';
                }
            }
        }

        return $spek;
    }

    /**
     * Polling NMS satu device lalu simpan satu baris metrik.
     *
     * @param array $snmp hasil SnmpKlien::get(OID_SISTEM) dari Perangkat::poll()
     */
    public static function pollDevice(array $d, array $snmp, string $community, float $timeout = 2.0): void
    {
        $ping   = self::ping($d['ip_address'], PHP_SAPI === 'cli' ? 4 : 3);
        $sumber = 'icmp';
        if ($ping === null) {
            // server tidak bisa ping: pakai waktu respon SNMP sebagai latency
            $sumber = 'snmp';
            $ping   = ['ok' => $snmp['ok'], 'ms' => $snmp['ok'] ? (float) $snmp['ms'] : null, 'loss' => $snmp['ok'] ? 0.0 : 100.0];
        }

        $res = ['cpu' => null, 'mem' => null, 'used' => null, 'total' => null];
        if ($snmp['ok']) {
            $res = self::cpuRam(new SnmpKlien($d['ip_address'], $community, (int) $d['snmp_port'], $timeout, 1), (string) $d['vendor']);
        }

        $uptime = $snmp['nilai']['sysUpTime'] ?? null;
        DB::table('d_device_nms_metric')->insert([
            'device_id'    => (int) $d['id'],
            'ping_status'  => $ping['ok'] ? 'Up' : 'Down',
            'ping_source'  => $sumber,
            'latency_ms'   => $ping['ms'],
            'packet_loss'  => $ping['loss'],
            'snmp_ok'      => $snmp['ok'] ? 1 : 0,
            'cpu_usage'    => $res['cpu'],
            'memory_usage' => $res['mem'],
            'memory_used'  => $res['used'],
            'memory_total' => $res['total'],
            'uptime_ticks' => is_int($uptime) ? $uptime : null,
            'checked_at'   => Waktu::format('Y-m-d H:i:s'),
        ]);
    }

    /** Metrik terakhir satu device. */
    public static function terakhir(int $deviceId): ?array
    {
        return Basis::satu('SELECT * FROM d_device_nms_metric WHERE device_id = ? ORDER BY id DESC LIMIT 1', [$deviceId]);
    }
}
