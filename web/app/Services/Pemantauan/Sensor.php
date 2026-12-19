<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/**
 * Tabel sensor satu device di halaman PT (Device Monitoring > PT ...): Ping, uptime, CPU, memory, lalu semua
 * interface (sama dengan dropdown interface di Traffic Monitoring) beserta grafik 24 jam terakhir.
 *
 * Tidak mengambil data baru dari perangkat; semuanya dari hasil polling yang sudah tersimpan.
 */
class Sensor
{
    /** Grafik kecil: 24 jam dibagi per 5 menit. */
    public const DETIK  = 86400;
    public const BUCKET = 300;

    /** Interface yang grafiknya boleh diminta sekaligus (satu halaman tabel). */
    public const MAKS_GRAFIK = 100;

    /**
     * Semua sensor device, urut seperti PRTG: sensor sistem dulu lalu interface menurut ifIndex.
     *
     * @param array|null $interface null = semua interface; [] = tanpa interface; baris d_device_interface = interface itu saja
     *
     * @return list<array{jenis: string, id: int, nama: string, status: string, pesan: string, label: string, nilai: string, urut: float}>
     */
    public static function daftar(array $d, ?array $interface = null): array
    {
        $m    = Metrik::terakhir((int) $d['id']);
        $port = match (true) {
            $interface !== null        => $interface ? [$interface] : [],
            default => Antarmuka::daftar((int) $d['id']),
        };
        if (! $d['last_poll'] && ! $m && ! $port) {
            return [];
        }

        $jeda  = Perangkat::statusTampil($d);
        $jeda  = in_array($jeda, ['Up', 'Down', 'Unknown'], true) ? null : $jeda; // Monitoring Off / SNMP Off / v3 Pending
        $batas = max(180, (int) $d['polling_interval'] * 3);
        $segar = static fn ($waktu) => $waktu && Waktu::detik($waktu) >= time() - $batas;
        $tgl  = static fn ($waktu) => $waktu ? Waktu::format('d-m-Y H:i:s', Waktu::detik($waktu)) : '-';
        $hasil = [];
        $tambah = static function (string $jenis, int $id, string $nama, string $status, string $pesan, string $label, string $nilai, float $urut) use (&$hasil, $jeda): void {
            if ($jeda !== null) {
                [$status, $pesan] = ['Paused', $jeda];
            }
            $hasil[] = compact('jenis', 'id', 'nama', 'status', 'pesan', 'label', 'nilai', 'urut');
        };
        $angka = self::angka(...);

        $basi = __('Belum ada data baru sejak') . ' ';

        // ===== sensor sistem =====
        if ($m) {
            $ambang = config('pemantauan.ambang');
            $baru   = $segar($m['checked_at']);
            $ms     = $m['latency_ms'] !== null ? (float) $m['latency_ms'] : null;
            $loss   = (float) $m['packet_loss'];
            [$s, $p] = match (true) {
                ! $baru                          => ['Unknown', $basi . $tgl($m['checked_at'])],
                $m['ping_status'] !== 'Up'       => ['Down', __('Tidak membalas ping')],
                $loss >= $ambang['packet_loss']  => ['Warning', 'Packet loss ' . $angka($loss) . '%'],
                (float) $ms >= $ambang['latency'] => ['Warning', __('Latency tinggi,') . ' ' . $angka($ms) . ' ms'],
                default                          => ['Up', 'OK'],
            };
            $tambah('ping', 0, 'Ping', $s, $p, 'Ping Time', $ms !== null ? $angka($ms) . ' msec' : 'No data', (float) $ms);
        }

        $snmpUp  = $d['status'] === 'Up';
        $snmpOk  = $snmpUp && $segar($d['last_poll']);
        $ticks   = $d['sys_uptime'] !== null ? (int) $d['sys_uptime'] : null;
        $snmpMsg = $d['status'] === 'Down' ? (__($d['last_error'] ?: 'Tidak membalas SNMP')) : $basi . $tgl($d['last_poll']);
        $snmpSt  = $d['status'] === 'Down' ? 'Down' : 'Unknown';
        $tambah('uptime', 0, 'SNMP System Uptime', $snmpOk ? 'Up' : $snmpSt, $snmpOk ? 'OK' : $snmpMsg, 'System Uptime', $snmpUp && $ticks !== null ? self::lama(intdiv($ticks, 100)) : 'No data', (float) $ticks);

        if ($m) {
            $sumber = [
                ['cpu', 'cpu_usage', 'SNMP CPU Load', 'Total', __('CPU tinggi,') . ' '],
                ['memory', 'memory_usage', 'Memory: main memory', 'Percent Available', __('Memory hampir penuh, terpakai') . ' '],
            ];
            foreach ($sumber as [$jenis, $kolom, $nama, $label, $teks]) {
                if ($m[$kolom] === null) {
                    continue; // perangkat tidak menyediakan datanya
                }
                $v = (float) $m[$kolom];
                [$s, $p] = match (true) {
                    ! $baru                  => ['Unknown', $basi . $tgl($m['checked_at'])],
                    $v >= $ambang[$jenis]    => ['Warning', $teks . $angka($v) . '%'],
                    default                  => ['Up', 'OK'],
                };
                $tampil = $jenis === 'memory' ? 100 - $v : $v;
                $tambah($jenis, 0, $nama, $s, $p, $label, self::persen($tampil), $tampil);
            }
        }

        // ===== interface =====
        $patokan = Waktu::detik((string) ($d['last_up'] ?: $d['last_poll'])) ?: time();
        foreach ($port as $i) {
            $hilang = ! $i['last_seen'] || Waktu::detik($i['last_seen']) < $patokan - $batas;
            if ($hilang && $interface === null) {
                continue; // sudah tidak ada di perangkat (mis. sesi PPPoE lama): tidak ikut di daftar, riwayatnya tetap tersimpan
            }
            [$s, $p] = match (true) {
                ! $snmpOk                                                           => ['Unknown', $d['status'] === 'Down' ? __('Device tidak membalas SNMP') : $snmpMsg],
                $hilang => ['Unknown', __('Sudah tidak ada di perangkat sejak') . ' ' . $tgl($i['last_seen'])],
                default => match (Antarmuka::statusTampil($i)) {
                    'Up'          => ['Up', 'OK'],
                    'Down'        => ['Down', __('Link interface down')],
                    'Disabled'    => ['Paused', __('Interface dinonaktifkan di perangkat')],
                    'Not Present' => ['Paused', __('Interface tidak terpasang')],
                    default       => ['Unknown', __('Status interface tidak diketahui')],
                },
            };
            $total = $i['rx_bps'] !== null && $i['tx_bps'] !== null ? (int) $i['rx_bps'] + (int) $i['tx_bps'] : null;
            $ada   = $total !== null && $s === 'Up';
            $tambah('port', (int) $i['id'], self::namaPort($i), $s, $p, 'Traffic Total', $ada ? self::mbit($total) : 'No data', $ada ? (float) $total : -1.0);
        }

        return $hasil;
    }

    /** 1.234,5 dalam bahasa Indonesia, 1,234.5 dalam bahasa Inggris. */
    private static function angka(float|int|string $v, int $des = 0): string
    {
        return app()->getLocale() === 'en' ? number_format((float) $v, $des) : number_format((float) $v, $des, ',', '.');
    }

    public static function namaPort(array $i): string
    {
        return 'Port ' . ($i['if_name'] ?: 'ifIndex-' . $i['if_index']) . ($i['if_alias'] ? ' (' . $i['if_alias'] . ')' : '') . ' Traffic';
    }

    /** Nilai di kolom Graph ditulis seperti PRTG: 0,66 Mbit/s, 1.962 Mbit/s, < 0,01 Mbit/s. */
    private static function mbit(int $bps): string
    {
        $v = $bps / 1e6;
        if ($v > 0 && $v < 0.01) {
            return '< ' . self::angka(0.01, 2) . ' Mbit/s';
        }

        return self::angka($v, $v > 0 && $v < 10 ? 2 : 0) . ' Mbit/s';
    }

    private static function persen(float $v): string
    {
        return match (true) {
            $v > 99 && $v < 100 => '>99 %',
            $v > 0 && $v < 1    => '<1 %',
            default             => self::angka($v) . ' %',
        };
    }

    /** 15 d, 7 h, 12 m */
    private static function lama(int $detik): string
    {
        return match (true) {
            $detik >= 86400 => intdiv($detik, 86400) . ' d',
            $detik >= 3600  => intdiv($detik, 3600) . ' h',
            default         => intdiv($detik, 60) . ' m',
        };
    }

    /**
     * [rentang, slot] grafik kecil dalam detik: 24 jam, atau sejak data pertama untuk device yang baru dipantau supaya
     * grafiknya langsung terlihat. Slot tidak lebih pendek dari jeda polling.
     */
    public static function skala(int $deviceId): array
    {
        $jeda = max(60, (int) DB::table('d_device_monitoring')->where('id', $deviceId)->value('polling_interval'));
        $awal = DB::table('d_device_nms_metric')->where('device_id', $deviceId)->where('checked_at', '>=', Waktu::format('Y-m-d H:i:s', time() - self::DETIK))->min('checked_at');
        $lama = min(self::DETIK, max(10 * $jeda, $awal ? time() - Waktu::detik($awal) : self::DETIK));

        return [$lama, $lama === self::DETIK ? self::BUCKET : min(self::BUCKET, max($jeda, (int) ceil($lama * self::BUCKET / self::DETIK)))];
    }

    /**
     * Titik grafik 24 jam terakhir: kunci ('ping', 'uptime', 'cpu', 'memory' atau id interface) => [[urutan bucket, nilai], ...].
     * Hanya interface yang diminta (baris yang sedang tampil di tabel).
     *
     * @param list<int> $interface
     */
    public static function grafik(int $deviceId, array $interface, bool $sistem, array $skala): array
    {
        [$lama, $slot] = $skala;
        $dari  = Waktu::format('Y-m-d H:i:s', time() - $lama);
        $hasil = [];

        if ($sistem) {
            $baris = Basis::semua(
                'SELECT FLOOR(TIMESTAMPDIFF(SECOND, ?, checked_at) / ?) AS b, AVG(latency_ms) AS ping, AVG(cpu_usage) AS cpu,
                        100 - AVG(memory_usage) AS memory, MAX(uptime_ticks) / 8640000 AS uptime
                 FROM d_device_nms_metric WHERE device_id = ? AND checked_at >= ? GROUP BY b ORDER BY b',
                [$dari, $slot, $deviceId, $dari]
            );
            foreach ($baris as $r) {
                foreach (['ping', 'cpu', 'memory', 'uptime'] as $k) {
                    if ($r[$k] !== null) {
                        $hasil[$k][] = [(int) $r['b'], round((float) $r[$k], 2)];
                    }
                }
            }
        }

        if ($interface) {
            // hanya interface milik device ini
            $interface = DB::table('d_device_interface')->where('device_id', $deviceId)
                ->whereIn('id', array_slice($interface, 0, self::MAKS_GRAFIK))->pluck('id')->all();
        }
        if ($interface) {
            // Tabel ini bisa jutaan baris: indeksnya dipaksa & query hanya memakai kolom di dalam indeks
            // (interface_id, checked_at, rx_bps, tx_bps; lihat UPDATE 2026-12-15 di database/d_device_traffic.sql)
            $baris = Basis::semua(
                'SELECT t.interface_id, FLOOR(TIMESTAMPDIFF(SECOND, ?, t.checked_at) / ?) AS b, ROUND(AVG(t.rx_bps + t.tx_bps)) AS v
                 FROM ' . Antarmuka::TABEL_TRAFFIC . ' t FORCE INDEX (idx_interface_checked)
                 WHERE t.interface_id IN ? AND t.checked_at >= ? GROUP BY t.interface_id, b ORDER BY t.interface_id, b',
                [$dari, $slot, $interface, $dari]
            );
            foreach ($baris as $r) {
                $hasil[(int) $r['interface_id']][] = [(int) $r['b'], (int) $r['v']];
            }
        }

        return $hasil;
    }
}
