<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/** Data halaman Analisis Trafik; isinya mengikuti Traffic Monitoring di portal dev.jwi.id. */
class Trafik
{
    /** kode => [label, detik]; 5m & 10m dibaca per detik (PerDetik), sisanya dari riwayat. */
    public const RENTANG = [
        '5m' => ['5 Menit', 300],
        '10m' => ['10 Menit', 600],
        '1h' => ['1 Jam', 3600],
        '6h' => ['6 Jam', 21600],
        '24h' => ['24 Jam', 86400],
        '7d' => ['7 Hari', 604800],
    ];

    public static function satu(int $id): ?array
    {
        return Basis::larik(DB::table('d_device_interface')->where('id', $id)->get())[0] ?? null;
    }

    /** Berubah kalau ada hasil polling baru; daftar interface hanya dikirim ulang kalau versinya berbeda. */
    public static function versi(array $d): string
    {
        $r = DB::table('d_device_interface')->where('device_id', $d['id'])->selectRaw('COUNT(*) AS n, MAX(updated_at) AS a, MAX(traffic_at) AS b')->first();

        return md5("{$d['status']}|{$r->n}|{$r->a}|{$r->b}");
    }

    /**
     * Semua interface satu device: [id, nama, alias, keterangan, speed (Mbps), status, rx, tx, waktu].
     * Tanpa nama kolom karena satu device bisa punya belasan ribu interface. $admin = status admin ikut di kolom terakhir.
     */
    public static function daftar(array $d, bool $admin = false): array
    {
        $isi = Basis::larik(DB::table('d_device_interface')->where('device_id', $d['id'])->orderBy('if_index')
            ->get(['id', 'if_index', 'if_name', 'if_alias', 'if_descr', 'speed_mbps', 'admin_status', 'oper_status', 'rx_bps', 'tx_bps', 'traffic_at']));
        $kembar = array_count_values(array_map(fn ($i) => (string) $i['if_name'], $isi));
        $angka = fn ($v) => $v === null ? null : (int) $v;

        return array_map(fn ($i) => [
            (int) $i['id'],
            // Nomor pembeda hanya untuk nama yang kembar (mis. sesi PPPoE lama & baru).
            $i['if_name'].($kembar[(string) $i['if_name']] > 1 ? ' #'.$i['if_index'] : ''),
            (string) $i['if_alias'],
            $i['if_descr'] === $i['if_name'] ? '' : (string) $i['if_descr'],
            (int) $i['speed_mbps'],
            Antarmuka::statusTampil($i, $d['status']),
            $angka($i['rx_bps']), $angka($i['tx_bps']), $i['traffic_at'],
            ...($admin ? [[1 => 'Up', 2 => 'Down'][(int) $i['admin_status']] ?? '-'] : []),
        ], $isi);
    }

    /**
     * Grafik satu interface: rata-rata per slot dari awal sampai akhir rentang; slot tanpa data = null supaya jam kosong terlihat kosong.
     * Waktu yang riwayat rincinya belum ada di sini diisi dari rekap per jam.
     *
     * @return array{label: list<string>, rx: list, tx: list, down: list, ringkas: array}
     */
    public static function grafik(array $i, string $rentang, ?int $slot = null): array
    {
        $detik = self::RENTANG[$rentang][1];
        $slot ??= max(60, (int) ceil($detik / 360));
        $kini = time();
        $awal = intdiv($kini - $detik, $slot) * $slot;
        $id = (int) $i['id'];
        $device = (int) $i['device_id'];
        $w = fn (int $t) => Waktu::format('Y-m-d H:i:s', $t);
        $r = new Rekap;

        $isi = $r->mentah(true, $id, $w($awal), $w($kini + 60), $slot);
        // Device tidak membalas = interface-nya tidak terbaca, dihitung downtime juga.
        $putus = $r->mentah(false, $device, $w($awal), $w($kini + 60), $slot);
        $rinci = $isi ? min(array_keys($isi)) : $kini;
        if ($rinci - $awal > 3600) {
            foreach ([[true, $id, &$isi], [false, $device, &$putus]] as [$interface, $nomor, &$tujuan]) {
                foreach ($r->rekap($interface, $nomor, Rekap::JAM, $w($awal)) as $t => $b) {
                    if ($t + 3600 <= $rinci) {
                        $tujuan[$awal + intdiv($t - $awal, $slot) * $slot] ??= $b;
                    }
                }
            }
            unset($tujuan);
        }

        $sejak = $i['created_at'] ? Waktu::detik($i['created_at']) : 0;
        $format = $detik > 86400 ? 'd/m H:i' : ($slot < 60 ? 'H:i:s' : 'H:i');
        $hasil = ['label' => [], 'rx' => [], 'tx' => [], 'down' => []];
        $n = $rx = $tx = 0;
        $maks = [null, null];
        for ($t = $awal; $t <= $kini; $t += $slot) {
            $b = $isi[$t] ?? null;
            $sampel = (int) ($b['sampel'] ?? 0);
            $gagal = $t + $slot > $sejak ? (int) ($putus[$t]['snmp_down'] ?? 0) : 0;
            $hasil['label'][] = Waktu::format($format, $t);
            $hasil['rx'][] = $sampel ? (int) $b['rx_avg'] : null;
            $hasil['tx'][] = $sampel ? (int) $b['tx_avg'] : null;
            $hasil['down'][] = $sampel + $gagal ? round(((int) ($b['down'] ?? 0) + $gagal) / ($sampel + $gagal) * 100, 2) : null;
            if ($sampel) {
                $n += $sampel;
                $rx += $b['rx_avg'] * $sampel;
                $tx += $b['tx_avg'] * $sampel;
                $maks = [max($maks[0], (int) $b['rx_max']), max($maks[1], (int) $b['tx_max'])];
            }
        }
        if (! array_filter($hasil['down'], fn ($v) => $v !== null)) {
            $hasil = array_map(fn () => [], $hasil);
        }

        return $hasil + ['ringkas' => [
            'sampel' => $n,
            'rx_avg' => $n ? (int) round($rx / $n) : null, 'tx_avg' => $n ? (int) round($tx / $n) : null,
            'rx_max' => $maks[0], 'tx_max' => $maks[1],
        ]];
    }
}
