<?php

namespace App\Services\Pemantauan;

/** Data halaman NMS Management (Live Monitoring); isinya mengikuti halaman Nms di portal dev.jwi.id. */
class Nms
{
    /** Grafik traffic live: 1 jam terakhir, satu slot per sekian detik. */
    public const SLOT = 30;

    /** Semua device + metrik terakhirnya. */
    public static function device(): array
    {
        $metrik = array_column(Basis::semua('SELECT m.* FROM d_device_nms_metric m
            JOIN (SELECT MAX(id) AS id FROM d_device_nms_metric GROUP BY device_id) t ON t.id = m.id'), null, 'device_id');
        $angka = fn ($v, int $desimal) => $v === null ? null : round((float) $v, $desimal);

        return array_map(function (array $d) use ($metrik, $angka) {
            $m = $metrik[$d['id']] ?? [];

            return [
                'id' => (int) $d['id'],
                'nama' => $d['hostname'],
                'ip' => $d['ip_address'],
                'vendor' => $d['vendor'],
                'model' => $d['model'],
                'grup' => $d['device_group'],
                'lokasi' => $d['lokasi'],
                'status' => Perangkat::statusTampil($d),
                'latency' => $angka($m['latency_ms'] ?? null, 2),
                'loss' => $angka($m['packet_loss'] ?? null, 2),
                'sumber' => $m['ping_source'] ?? null,
                'cpu' => $angka($m['cpu_usage'] ?? null, 1),
                'mem' => $angka($m['memory_usage'] ?? null, 1),
                'mem_byte' => ($m['memory_total'] ?? null) ? [(int) $m['memory_used'], (int) $m['memory_total']] : null,
                'uptime' => $d['sys_uptime'] !== null && $d['status'] === 'Up' ? SnmpKlien::formatUptime((int) $d['sys_uptime']) : null,
                'poll' => $d['last_poll'],
                'interval' => (int) $d['polling_interval'],
            ];
        }, Perangkat::semua());
    }
}
