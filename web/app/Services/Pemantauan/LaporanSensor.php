<?php

namespace App\Services\Pemantauan;

/**
 * Laporan history satu sensor (tab History di halaman sensor & Export PDF), susunannya mengikuti History Monitoring di NMS
 * dev.jwi.id: kepala laporan, satu baris per rentang waktu, lalu riwayat status. Kolomnya sesuai jenis sensor.
 * Datanya dari SensorDetail::butir(), digambar oleh public/js/laporan-sensor.js.
 */
class LaporanSensor
{
    /** Pilihan periode: kode => [label, detik]. 5 & 10 menit memakai data per detik (PerDetik). */
    public const PERIODE = [
        '5m' => ['5 Menit', 300],
        '10m' => ['10 Menit', 600],
        '1h' => ['1 Jam', 3600],
        '6h' => ['6 Jam', 21600],
        '12h' => ['12 Jam', 43200],
        '24h' => ['24 Jam', 86400],
        '7d' => ['7 Hari', 604800],
        '30d' => ['30 Hari', 2592000],
    ];

    /** Logo di Export PDF: slug (nama berkas di public/logo/perusahaan) => [nama, warna kop]. */
    public const PERUSAHAAN = [
        'juragan-wifi-indonesia' => ['PT. Juragan Wifi Indonesia', '#E8461B'],
        'genezis-mitra-technology' => ['PT. Genezis Mitra Technology', '#2F5A2C'],
        'norlec-telekomunikasi-indonesia' => ['PT. Norlec Telekomunikasi Indonesia', '#0E5FA8'],
        'rtiga-global-media' => ['PT. Rtiga Global Media', '#1F7BC1'],
    ];

    /** Tanggal custom paling jauh ke belakang (hari), sama dengan lama simpan rekap harian. */
    public const PALING_LAMA = 365;

    /** Lama periode (detik, paling lama) => lama satu baris (detik). Lebih dari itu = per hari. */
    private const BUCKET = [300 => 10, 600 => 20, 3600 => 300, 21600 => 900, 43200 => 1800, 86400 => 3600, 604800 => 10800];

    /** Riwayat status yang dikirim (terbaru); selebihnya hanya dihitung. */
    private const MAKS_STATUS = 100;

    /** Kolom per jenis sensor: [kanal, nilai yang diambil, nama, satuan, warna, ikut digambar di grafik]. Kolom pertama = yang utama. */
    private const KOLOM = [
        'ping' => [
            ['ping', 'avg', 'Ping Time', 'msec', 'ping', true],
            ['ping', 'min', 'Minimum', 'msec', 'min', true],
            ['ping', 'max', 'Maximum', 'msec', 'maks', true],
            ['loss', 'avg', 'Packet Loss', '%', 'loss', true],
        ],
        'uptime' => [
            ['uptime', 'max', 'System Uptime', 'd', 'ping', true],
            ['uptime', 'min', 'Minimum', 'd', 'min', true],
        ],
        'cpu' => [
            ['cpu', 'avg', 'CPU Load', '%', 'ping', true],
            ['cpu', 'min', 'Minimum', '%', 'min', true],
            ['cpu', 'max', 'Maximum', '%', 'maks', true],
        ],
        'memory' => [
            ['mem', 'avg', 'Percent Available', '%', 'ping', true],
            ['mem', 'min', 'Minimum', '%', 'min', true],
            ['mem', 'max', 'Maximum', '%', 'maks', true],
            ['free', 'avg', 'Available Memory', 'MByte', 'loss', false],
        ],
        'port' => [
            ['total', 'avg', 'Traffic Total', 'Mbit/s', 'ping', true],
            ['rx', 'avg', 'Traffic In', 'Mbit/s', 'min', true],
            ['tx', 'avg', 'Traffic Out', 'Mbit/s', 'maks', true],
            ['total', 'min', 'Minimum Total', 'Mbit/s', 'loss', false],
            ['total', 'max', 'Maximum Total', 'Mbit/s', 'loss', false],
        ],
    ];

    /** Periode / tanggal custom jadi [dari, sampai, label, detik]; dari & sampai = detik unix, hari dihitung dalam WIB. */
    public static function rentang(string $periode, string $mulai = '', string $akhir = ''): array
    {
        $sah = static fn (string $s) => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $s, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if ($sah($mulai) && $sah($akhir) && $mulai <= $akhir) {
            $mulai = max($mulai, Waktu::format('Y-m-d', time() - self::PALING_LAMA * 86400));
            $akhir = max($mulai, $akhir);
            $tulis = static fn (string $t) => implode('-', array_reverse(explode('-', $t)));
            $dari = Waktu::detik($mulai.' 00:00:00');
            $sampai = Waktu::detik($akhir.' 00:00:00') + 86400;

            return [$dari, $sampai, __(':a s/d :b', ['a' => $tulis($mulai), 'b' => $tulis($akhir)]), $sampai - $dari];
        }

        [$label, $detik] = self::PERIODE[$periode] ?? self::PERIODE['24h'];

        return [time() - $detik, time(), __(':periode terakhir', ['periode' => __($label)]), $detik];
    }

    public static function buat(array $device, SensorDetail $sensor, int $dari, int $sampai, int $detik): array
    {
        $interval = max(1, (int) $device['polling_interval']);
        $perDetik = PerDetik::perDetik($detik);
        $kolom = self::KOLOM[$sensor->jenis()];

        $bucket = 86400;
        foreach (self::BUCKET as $batas => $b) {
            if ($detik <= $batas) {
                $bucket = $b;
                break;
            }
        }
        // data lama hanya tersimpan per jam / per hari; satu baris tidak boleh lebih pendek dari itu
        $langkah = $perDetik ? 0 : $sensor->langkah($dari);
        $bucket = max($bucket, $langkah);

        // baris selalu mulai di jam / menit bulat (dihitung dari tengah malam)
        $kini = time();
        $akhir = min($sampai, $kini);
        $malam = Waktu::detik(Waktu::format('Y-m-d 00:00:00', $dari));
        $awal = $malam + intdiv($dari - $malam, $bucket) * $bucket;

        $baris = [];
        for ($t = $awal; $t < $akhir; $t += $bucket) {
            $baris[] = ['n' => 0, 'down' => 0, 'tutup' => 0, 'jml' => [], 'bobot' => [], 'min' => [], 'max' => []];
        }

        // satu sampel dianggap mewakili waktu sampai sampel berikutnya, paling lama $tahan detik (dasar Coverage);
        // jeda lebih dari $putus detik = status tidak diketahui
        $tahan = $perDetik && $sensor->jenis() !== 'uptime' ? 10 : (int) ceil($interval * 1.5);
        $putus = max(180, $interval * 3);

        $status = [];
        $segmen = static function (string $s, int $a, int $b) use (&$status): void {
            if ($b <= $a) {
                return;
            }
            $k = count($status) - 1;
            if ($k >= 0 && $status[$k][0] === $s && $status[$k][2] >= $a) {
                $status[$k][2] = $b;
            } else {
                $status[] = [$s, $a, $b];
            }
        };

        $lama = ['Up' => 0, 'Down' => 0];
        $baik = $gagal = 0;
        $jumlah = $bobot = $terakhir = [];
        $olah = function (array $x, int $lanjut) use (&$baris, &$lama, &$baik, &$gagal, &$jumlah, &$bobot, &$terakhir, $segmen, $awal, $akhir, $bucket, $langkah, $interval, $tahan, $putus): void {
            [$t, $n, $down, $berat, $avg, $min, $max] = $x;
            $k = intdiv($t - $awal, $bucket);
            if ($t < $awal || ! isset($baris[$k])) {
                return;
            }
            $r = &$baris[$k];
            $r['n'] += $n;
            $r['down'] += $down;
            foreach ($avg as $c => $v) {
                if ($v === null) {
                    continue;
                }
                $r['jml'][$c] = ($r['jml'][$c] ?? 0) + $v * $berat;
                $r['bobot'][$c] = ($r['bobot'][$c] ?? 0) + $berat;
                $r['min'][$c] = min($r['min'][$c] ?? INF, $min[$c] ?? $v);
                $r['max'][$c] = max($r['max'][$c] ?? -INF, $max[$c] ?? $v);
                $jumlah[$c] = ($jumlah[$c] ?? 0) + $v * $berat;
                $bobot[$c] = ($bobot[$c] ?? 0) + $berat;
                $terakhir[$c] = $v;
            }
            unset($r);
            $baik += $n - $down;
            $gagal += $down;

            if ($langkah) { // rekap: yang diketahui hanya berapa banyak sampel yang down, bukan jam pastinya
                $ujung = min($t + $langkah, $akhir);
                $tutup = min($ujung - $t, $n * $interval);
                $baris[$k]['tutup'] += $tutup;
                $mati = (int) round($tutup * $down / max(1, $n));
                $lama['Down'] += $mati;
                $lama['Up'] += $tutup - $mati;
                $segmen($down === 0 ? 'Up' : ($down >= $n ? 'Down' : 'Warning'), $t, $ujung);
                $segmen('Unknown', $ujung, $lanjut);

                return;
            }

            for ($a = $t, $b = min($lanjut, $t + $tahan, $akhir); $a < $b; $a = $ujung) { // dibagi ke baris yang dilewati
                $j = intdiv($a - $awal, $bucket);
                $ujung = min($b, $awal + ($j + 1) * $bucket);
                $baris[$j]['tutup'] += $ujung - $a;
            }
            $s = $down ? 'Down' : 'Up';
            $ujung = $lanjut - $t > $putus ? $t + $interval : $lanjut;
            $lama[$s] += max(0, $ujung - $t);
            $segmen($s, $t, $ujung);
            $segmen('Unknown', $ujung, $lanjut);
        };

        $lalu = null;
        foreach ($sensor->butir($awal, $akhir, $perDetik, $langkah) as $x) {
            if ($lalu !== null) {
                $olah($lalu, $x[0]);
            }
            $lalu = $x;
        }
        if ($lalu !== null) {
            $olah($lalu, $akhir);
        }

        $hasil = [];
        foreach ($baris as $k => $r) {
            $a = $awal + $k * $bucket;
            $b = min($a + $bucket, $akhir);
            $isi = [$a, $b];
            foreach ($kolom as [$c, $jenis]) {
                $isi[] = match (true) {
                    empty($r['bobot'][$c]) => null,
                    $jenis === 'avg' => round($r['jml'][$c] / $r['bobot'][$c], 4),
                    default => round($r[$jenis][$c], 4),
                };
            }
            $isi[] = $r['n'] ? round($r['down'] / $r['n'] * 100, 4) : null;
            $isi[] = $r['n'] ? min(100, round($r['tutup'] / ($b - $a) * 100, 2)) : 0;
            $hasil[] = $isi;
        }

        $rerata = static function (int $k) use ($hasil): ?float {
            $x = array_filter(array_column($hasil, $k), static fn ($v) => $v !== null);

            return $x ? round(array_sum($x) / count($x), 4) : null;
        };
        $persen = static fn ($a, $b) => $a + $b > 0 ? round($a / ($a + $b) * 100, 2) : null;

        // baris "Average (...)" di kepala laporan; uptime tidak punya rata-rata yang berarti, jadi nilai terakhirnya
        $rata = [];
        foreach ($kolom as [$c, $jenis, $nama, $satuan]) {
            if ($sensor->jenis() === 'uptime') {
                $rata = [['System Uptime:', $terakhir[$c] ?? null, $satuan]];
            } elseif ($jenis === 'avg' && $c !== 'loss') {
                $rata[] = ["Average ({$nama}):", empty($bobot[$c]) ? null : round($jumlah[$c] / $bobot[$c], 4), $satuan];
            }
        }

        // PT > Judul > Sub Judul > device; belum ditempatkan = grup device
        $pt = $device['pt'] ?? null;
        $jalur = $pt ? (Judul::pohon($pt)[(int) ($device['judul_id'] ?? 0)]['jalur'] ?? null) : null;
        $induk = $jalur !== null ? explode(' › ', $jalur) : array_filter([(string) ($device['device_group'] ?? '')], 'strlen');

        return [
            'id' => $sensor->id(),
            'nama' => $sensor->nama(),
            'zona' => (int) Waktu::format('Z'), // jam ditampilkan dalam WIB, bukan zona waktu komputer pembaca
            'waktu' => $kini,
            'dari' => $awal,
            'sampai' => max($awal, $akhir),
            'bucket' => $bucket,
            'langkah' => $langkah,
            'tipe' => $sensor->tipe().' ('.$interval.' s Interval)',
            'jalur' => implode(' > ', array_merge(array_filter([Judul::PT[$pt] ?? null]), $induk, [$device['hostname']])),
            'device' => $device['hostname'],
            'kolom' => array_map(static fn ($k) => ['nama' => $k[2], 'satuan' => $k[3], 'warna' => $k[4], 'grafik' => $k[5]], $kolom),
            'up' => [$persen($lama['Up'], $lama['Down']), $lama['Up']],
            'down' => [$persen($lama['Down'], $lama['Up']), $lama['Down']],
            'good' => [$persen($baik, $gagal), $baik],
            'failed' => [$persen($gagal, $baik), $gagal],
            'rata' => $rata,
            'baris' => $hasil, // [dari, sampai, ...kolom, downtime %, coverage %]
            'nilai' => count(array_filter($baris, static fn ($r) => $r['n'] > 0)),
            'rerata' => array_map($rerata, range(2, count($kolom) + 3)),
            'status' => array_slice($status, -self::MAKS_STATUS),
            'nStatus' => count($status),
        ];
    }
}
