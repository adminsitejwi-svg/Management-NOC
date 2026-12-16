<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/**
 * Interface & traffic RX/TX tiap device: walk IF-MIB -> simpan counter octets terakhir di d_device_interface
 * -> rate = selisih counter x 8 / selisih detik -> riwayat di d_device_interface_traffic.
 */
class Antarmuka
{
    public const TABEL_TRAFFIC = 'd_device_interface_traffic';

    /** Riwayat traffic disimpan sekian hari. */
    public const RETENSI_HARI = 7;

    /** Selisih waktu minimal antar sampel (detik) agar rate tidak melonjak karena interval terlalu pendek. */
    public const JEDA_MIN = 10;

    /** Kolom IF-MIB yang di-walk (nama => OID kolom). */
    public const OID_INFO = [
        'name'  => '1.3.6.1.2.1.31.1.1.1.1',  // ifName
        'descr' => '1.3.6.1.2.1.2.2.1.2',     // ifDescr
        'alias' => '1.3.6.1.2.1.31.1.1.1.18', // ifAlias (comment interface)
        'speed' => '1.3.6.1.2.1.31.1.1.1.15', // ifHighSpeed (Mbps)
        'admin' => '1.3.6.1.2.1.2.2.1.7',     // ifAdminStatus
        'oper'  => '1.3.6.1.2.1.2.2.1.8',     // ifOperStatus
    ];

    /** Counter 64-bit (ifHCInOctets / ifHCOutOctets). */
    public const OID_HC = [
        'in'  => '1.3.6.1.2.1.31.1.1.1.6',
        'out' => '1.3.6.1.2.1.31.1.1.1.10',
    ];

    /** Counter 32-bit (ifInOctets / ifOutOctets), cadangan kalau perangkat tidak membalas counter 64-bit. */
    public const OID_32 = [
        'in'  => '1.3.6.1.2.1.2.2.1.10',
        'out' => '1.3.6.1.2.1.2.2.1.16',
    ];

    /** Kolom yang tidak selalu dihitung ulang; nilai lamanya dipertahankan. */
    private const HITUNGAN = [
        'counter_bit' => 64, 'in_octets' => null, 'out_octets' => null, 'counter_at' => null,
        'rx_bps' => null, 'tx_bps' => null, 'traffic_at' => null,
    ];

    /** Perangkat yang gagal counter 64-bit tidak dicoba lagi selama sekian detik (langsung pakai 32-bit). */
    private const HC_GAGAL_TTL = 3600;

    /**
     * Status interface untuk tampilan: Up / Down / Disabled / Not Present / Unknown.
     * Device yang sedang tidak membalas SNMP = Unknown (data interface terakhir sudah tidak pasti).
     */
    public static function statusTampil(array $i, ?string $statusDevice = 'Up'): string
    {
        if ($statusDevice !== 'Up') {
            return 'Unknown';
        }
        if ((int) $i['admin_status'] === 2) {
            return 'Disabled';
        }

        return match ((int) $i['oper_status']) {
            1       => 'Up',
            2, 7    => 'Down',
            6       => 'Not Present',
            default => 'Unknown',
        };
    }

    /**
     * Polling traffic satu device (community sudah didekripsi), simpan interface + sampel traffic.
     *
     * @return array{ok: bool, interface: int, sampel: int, bit: int|null, error: string|null}
     */
    public static function pollDevice(array $d, string $community, float $timeout = 2.0): array
    {
        $klien = new SnmpKlien($d['ip_address'], $community, (int) $d['snmp_port'], $timeout, 1);

        $info = $klien->walkTabel(self::OID_INFO, 10);
        if (! $info['ok']) {
            return ['ok' => false, 'interface' => 0, 'sampel' => 0, 'bit' => null, 'error' => $info['error']];
        }

        // counter 64-bit dulu; tidak dibalas / kosong -> counter 32-bit
        $kunciHc = 'dm_traffic_hc_gagal_' . (int) $d['id'];
        $counter = null;
        $bit     = 64;
        if (! cache($kunciHc)) {
            $hc = $klien->walkTabel(self::OID_HC, 20);
            if ($hc['ok'] && $hc['data']['in']) {
                $counter = $hc['data'];
            } else {
                cache()->put($kunciHc, 1, self::HC_GAGAL_TTL);
            }
        }
        if ($counter === null) {
            $bit = 32;
            $c32 = $klien->walkTabel(self::OID_32, 20);
            if (! $c32['ok']) {
                return ['ok' => false, 'interface' => 0, 'sampel' => 0, 'bit' => null, 'error' => $c32['error']];
            }
            $counter = $c32['data'];
        }

        return self::simpan($d, $info['data'], $counter, $bit) + ['ok' => true, 'bit' => $bit, 'error' => null];
    }

    /** Simpan hasil walk: upsert interface, hitung rate dari counter sebelumnya, catat sampel. */
    private static function simpan(array $d, array $info, array $counter, int $bit): array
    {
        $deviceId = (int) $d['id'];
        $now      = time();
        $sekarang = Waktu::format('Y-m-d H:i:s', $now);
        $teks     = static fn ($x) => is_string($x) && $x !== '' ? mb_substr(mb_convert_encoding($x, 'UTF-8', 'UTF-8'), 0, 255) : null;
        $angka    = static fn ($x) => is_int($x) ? $x : null;

        $lama = [];
        foreach (Basis::larik(DB::table('d_device_interface')->where('device_id', $deviceId)->get()) as $r) {
            $lama[(int) $r['if_index']] = $r;
        }

        $indeks = array_unique(array_merge(array_keys($info['name']), array_keys($info['descr']), array_keys($info['oper'])));
        $indeks = array_filter(array_map('intval', $indeks), static fn ($i) => $i > 0);
        sort($indeks, SORT_NUMERIC);

        $jumlah = 0;
        $sampel = [];
        $simpan = [];
        foreach ($indeks as $idx) {
            $nama  = $teks($info['name'][$idx] ?? null) ?? $teks($info['descr'][$idx] ?? null) ?? 'ifIndex-' . $idx;
            $speed = $angka($info['speed'][$idx] ?? null);
            $rxC   = self::counterValid($counter['in'][$idx] ?? null);
            $txC   = self::counterValid($counter['out'][$idx] ?? null);

            $baris = [
                'if_name'      => $nama,
                'if_descr'     => $teks($info['descr'][$idx] ?? null),
                'if_alias'     => $teks($info['alias'][$idx] ?? null),
                'speed_mbps'   => $speed !== null && $speed >= 0 ? $speed : null,
                'admin_status' => $angka($info['admin'][$idx] ?? null),
                'oper_status'  => $angka($info['oper'][$idx] ?? null),
                'last_seen'    => $sekarang,
                'updated_at'   => $sekarang,
            ];

            $l          = $lama[$idx] ?? null;
            $simpanBase = true; // counter sekarang jadi patokan polling berikutnya
            if ($rxC !== null && $txC !== null && $l && $l['in_octets'] !== null && $l['out_octets'] !== null
                && $l['counter_at'] && (int) $l['counter_bit'] === $bit) {
                $jeda = $now - Waktu::detik($l['counter_at']);
                if ($jeda < self::JEDA_MIN) {
                    $simpanBase = false; // terlalu dekat: tunggu polling berikutnya, patokan lama dipakai
                } else {
                    $dRx = self::selisih($rxC, $l['in_octets'], $bit);
                    $dTx = self::selisih($txC, $l['out_octets'], $bit);
                    if ($dRx !== null && $dTx !== null) {
                        $rx   = (int) round($dRx * 8 / $jeda);
                        $tx   = (int) round($dTx * 8 / $jeda);
                        $maks = $speed ? $speed * 1e6 * 1.5 : null; // lonjakan tidak wajar (> 150% speed) diabaikan
                        if ($maks === null || ($rx <= $maks && $tx <= $maks)) {
                            $baris += ['rx_bps' => $rx, 'tx_bps' => $tx, 'traffic_at' => $sekarang];
                            $sampel[$idx] = [$rx, $tx, (int) (self::statusTampil($baris) === 'Down')];
                        }
                    }
                }
            }
            if ($simpanBase) {
                $baris += ['counter_bit' => $bit, 'in_octets' => $rxC, 'out_octets' => $txC, 'counter_at' => $rxC !== null ? $sekarang : null];
            }

            // Semua baris punya kolom yang sama supaya bisa disimpan sekaligus.
            $simpan[] = $baris + array_intersect_key($l ?? [], self::HITUNGAN) + self::HITUNGAN
                + ['device_id' => $deviceId, 'if_index' => $idx, 'created_at' => $sekarang];
            $jumlah++;
        }

        // Satu device bisa punya ribuan interface: disimpan per kelompok dalam satu transaksi.
        DB::transaction(function () use ($simpan, $sampel, $deviceId, $sekarang) {
            foreach (array_chunk($simpan, 200) as $isi) {
                DB::table('d_device_interface')->upsert($isi, ['device_id', 'if_index'], array_diff(array_keys($isi[0]), ['device_id', 'if_index', 'created_at']));
            }
            $id = $sampel ? DB::table('d_device_interface')->where('device_id', $deviceId)->pluck('id', 'if_index') : [];
            $batch = [];
            foreach ($sampel as $idx => [$rx, $tx, $down]) {
                $batch[] = ['device_id' => $deviceId, 'interface_id' => $id[$idx], 'rx_bps' => $rx, 'tx_bps' => $tx, 'down' => $down, 'checked_at' => $sekarang];
            }
            foreach (array_chunk($batch, 500) as $isi) {
                DB::table(self::TABEL_TRAFFIC)->insert($isi);
            }
        });

        return ['interface' => $jumlah, 'sampel' => count($sampel)];
    }

    /** Counter octets valid = angka bulat >= 0 (int atau string angka untuk Counter64 besar). */
    public static function counterValid($v): ?string
    {
        if (is_int($v) && $v >= 0) {
            return (string) $v;
        }

        return is_string($v) && ctype_digit($v) ? $v : null;
    }

    /**
     * Selisih counter (baru - lama). Counter 32-bit yang berputar balik dihitung wrap,
     * counter 64-bit yang turun = reset/reboot (null, tidak dicatat).
     */
    public static function selisih(string $baru, string $lama, int $bit): ?float
    {
        $cmp = strlen($baru) <=> strlen($lama) ?: strcmp($baru, $lama);
        if ($cmp >= 0) {
            return strlen($baru) <= 18 ? (float) ((int) $baru - (int) $lama) : (float) $baru - (float) $lama;
        }

        return $bit === 32 ? (float) $baru + 4294967296.0 - (float) $lama : null;
    }

    /** Semua interface satu device, urut ifIndex. */
    public static function daftar(int $deviceId): array
    {
        return Basis::larik(DB::table('d_device_interface')->where('device_id', $deviceId)->orderBy('if_index')->get());
    }

    public static function satu(int $deviceId, int $id): ?array
    {
        return Basis::larik(DB::table('d_device_interface')->where('device_id', $deviceId)->where('id', $id)->get())[0] ?? null;
    }
}
