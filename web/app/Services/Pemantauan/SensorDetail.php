<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/**
 * Data halaman satu sensor (DeviceMonitoring/sensor/{id}/{sensor}): Overview, Live Data, 24 hours, 30 days, 365 days.
 * {sensor} = ping, uptime, cpu, memory, atau id interface (d_device_interface.id).
 *
 * Nilai dikirim dalam satuan tampilan (Mbit/s, msec, %, d, MByte); downtime & coverage dalam persen.
 */
class SensorDetail
{
    /** kode => [lama rentang (detik), lama satu baris (detik)]; live = per detik (PerDetik). */
    public const RENTANG = [
        'live' => [300, 0],
        '24h'  => [86400, 300],
        '30d'  => [2592000, 3600],
        '365d' => [31536000, 86400],
    ];

    /** Kanal per jenis: kunci kolom => [ID, nama, satuan, warna, pembagi ke satuan tampilan]. */
    private const KANAL = [
        'port' => [
            'total' => [-1, 'Traffic Total', 'Mbit/s', 'var(--sd-1)', 1e6],
            'rx'    => [0, 'Traffic In', 'Mbit/s', 'var(--sd-2)', 1e6],
            'tx'    => [1, 'Traffic Out', 'Mbit/s', 'var(--sd-3)', 1e6],
        ],
        'ping' => [
            'ping' => [0, 'Ping Time', 'msec', 'var(--sd-1)', 1],
            'loss' => [1, 'Packet Loss', '%', 'var(--sd-3)', 1],
        ],
        'uptime' => ['uptime' => [0, 'System Uptime', 'd', 'var(--sd-1)', 8640000]],
        'cpu'    => ['cpu' => [0, 'Total', '%', 'var(--sd-1)', 1]],
        'memory' => [
            'mem'  => [0, 'Percent Available', '%', 'var(--sd-1)', 1],
            'free' => [1, 'Available Memory', 'MByte', 'var(--sd-3)', 1048576],
        ],
    ];

    private const NAMA = ['ping' => 'Ping', 'uptime' => 'SNMP System Uptime', 'cpu' => 'SNMP CPU Load', 'memory' => 'Memory: main memory'];
    private const TIPE = ['ping' => 'Ping', 'uptime' => 'SNMP System Uptime', 'cpu' => 'SNMP CPU Load', 'memory' => 'SNMP Memory'];

    private Rekap $m;
    private bool $isPort;
    private string $jenis;

    /** @param array|null $if baris d_device_interface; null = sensor sistem */
    private function __construct(private array $d, string $sensor, private ?array $if)
    {
        $this->m      = new Rekap();
        $this->isPort = $if !== null;
        $this->jenis  = $this->isPort ? 'port' : $sensor;
    }

    /** null = sensor tidak ada di device ini. */
    public static function buka(array $d, string $sensor): ?self
    {
        if (isset(self::NAMA[$sensor])) {
            return new self($d, $sensor, null);
        }
        $if = ctype_digit($sensor) ? Antarmuka::satu((int) $d['id'], (int) $sensor) : null;

        return $if ? new self($d, $sensor, $if) : null;
    }

    public function nama(): string
    {
        return $this->isPort ? Sensor::namaPort($this->if) : self::NAMA[$this->jenis];
    }

    public function tipe(): string
    {
        return $this->isPort ? 'SNMP Traffic ' . (int) $this->if['counter_bit'] . 'bit' : self::TIPE[$this->jenis];
    }

    /** port, ping, uptime, cpu, memory. */
    public function jenis(): string
    {
        return $this->jenis;
    }

    /** Riwayat rinci (tiap polling) sensor ini disimpan sekian hari; yang lebih lama tinggal rekap per jam / per hari. */
    public function hariRinci(): int
    {
        return $this->isPort ? Antarmuka::RETENSI_HARI : Metrik::RETENSI_HARI;
    }

    public function kanal(): array
    {
        return array_map(static fn ($k) => ['id' => $k[0], 'nama' => $k[1], 'satuan' => $k[2], 'warna' => $k[3]], array_values(self::KANAL[$this->jenis]));
    }

    public function id(): int
    {
        return (int) ($this->isPort ? $this->if['id'] : $this->d['id']);
    }

    /** Device yang down sebelum interface ini ada tidak dihitung sebagai downtime interface. */
    private function sejak(): string
    {
        return $this->isPort && $this->if['created_at'] ? $this->if['created_at'] : '2000-01-01 00:00:00';
    }

    private function kolomDown(): string
    {
        return $this->isPort ? 'down' : ($this->jenis === 'ping' ? 'ping_down' : 'snmp_down');
    }

    /** Bagian atas halaman + nilai tabel Channel di Overview. */
    public function kepala(): array
    {
        $interval = max(1, (int) $this->d['polling_interval']);
        $sejak    = $this->sejak();
        $total    = $this->m->total($this->isPort, $this->id(), $sejak);
        $up       = $this->m->terakhir($this->isPort, $this->id(), $this->kolomDown(), false, $sejak);
        $down     = $this->m->terakhir($this->isPort, $this->id(), $this->kolomDown(), true, $sejak);
        $n        = (int) ($total['sampel'] ?? 0);
        $nDown    = (int) ($total[$this->kolomDown()] ?? 0);

        if ($this->isPort) {
            // device tidak membalas SNMP = interface-nya tidak terbaca, dihitung down juga
            $deviceId = (int) $this->d['id'];
            $putus    = (int) ($this->m->total(false, $deviceId, $sejak)['snmp_down'] ?? 0);
            $n += $putus;
            $nDown += $putus;
            $down = max((string) $down, (string) $this->m->terakhir(false, $deviceId, 'snmp_down', true, $sejak)) ?: null;
        }

        $awal  = $this->isPort ? $sejak : $this->pertama();
        $lama  = $awal ? max($interval, time() - Waktu::detik($awal)) : 0;
        $s     = null;
        foreach (Sensor::daftar($this->d, $this->if ?? []) as $x) {
            // CPU & memory tidak punya nilai saat SNMP tidak membalas: ikuti keadaan SNMP-nya
            if ($x['jenis'] === $this->jenis || ($x['jenis'] === 'uptime' && $x['status'] !== 'Up' && in_array($this->jenis, ['cpu', 'memory'], true))) {
                $s = $x;
            }
        }
        $ms = static fn ($w) => $w ? Waktu::detik($w) * 1000 : null;

        return [
            'status'   => $s['status'] ?? 'Unknown',
            'pesan'    => $s['pesan'] ?? __('Belum ada data dari perangkat'),
            'scan'     => $ms($this->d['last_poll']),
            'up'       => $ms($up),
            'down'     => $ms($down),
            'downtime' => $n ? $nDown / $n * 100 : null,
            'coverage' => $n && $lama ? min(100, $n * $interval / $lama * 100) : null,
            'tipe'     => $this->tipe(),
            'interval' => $interval,
            'id'       => $this->id(),
            'kanal'    => $this->nilaiKanal($total),
        ];
    }

    /** Waktu data pertama device ini yang masih tersimpan. */
    private function pertama(): ?string
    {
        $w  = [Basis::satu('SELECT MIN(checked_at) AS w FROM d_device_nms_metric WHERE device_id = ?', [$this->id()])['w'] ?? null];
        $w[] = Basis::satu('SELECT MIN(waktu) AS w FROM d_device_nms_rekap WHERE device_id = ? AND skala = ?', [$this->id(), Rekap::JAM])['w'] ?? null;
        $w[] = Basis::satu('SELECT MIN(waktu) AS w FROM d_device_nms_rekap WHERE device_id = ? AND skala = ? AND waktu < ?', [$this->id(), Rekap::HARI, Waktu::format('Y-m-d 00:00:00', Waktu::detik('-31 days'))])['w'] ?? null;
        $w = array_filter($w);

        return $w ? max(min($w), Waktu::format('Y-m-d H:i:s', time() - self::RENTANG['365d'][0])) : null;
    }

    /** Nilai mentah tiap kanal dari satu baris d_device_nms_metric. */
    private static function nilaiNms(array $r): array
    {
        return [
            'ping'   => $r['latency_ms'],
            'loss'   => $r['packet_loss'],
            'cpu'    => $r['cpu_usage'],
            'mem'    => $r['memory_usage'] !== null ? 100 - $r['memory_usage'] : null,
            'free'   => $r['memory_total'] !== null && $r['memory_used'] !== null ? $r['memory_total'] - $r['memory_used'] : null,
            'uptime' => $r['uptime_ticks'],
        ];
    }

    private static function nilaiPort($rx, $tx): array
    {
        return $rx === null || $tx === null ? [] : ['rx' => $rx, 'tx' => $tx, 'total' => $rx + $tx];
    }

    /** Ubah ke satuan tampilan, urut sesuai kanal. */
    private function tampil(array $nilai, string $akhiran = ''): array
    {
        $hasil = [];
        foreach (self::KANAL[$this->jenis] as $k => $info) {
            $v       = $nilai[$k . $akhiran] ?? null;
            $hasil[] = $v === null ? null : round($v / $info[4], 4);
        }

        return $hasil;
    }

    /** [terakhir, minimum, maksimum] tiap kanal. */
    private function nilaiKanal(array $total): array
    {
        if ($this->isPort) {
            $akhir = self::nilaiPort($this->if['rx_bps'], $this->if['tx_bps']);
        } else {
            $r     = Metrik::terakhir($this->id());
            $akhir = $r ? self::nilaiNms($r) : [];
        }

        return array_map(null, $this->tampil($akhir), $this->tampil($total, '_min'), $this->tampil($total, '_max'));
    }

    /**
     * Baris tabel + titik grafik satu rentang, terbaru dulu: [waktu (ms), [nilai kanal], downtime %, coverage %, detik data].
     *
     * @param int $sejak khusus live: hanya baris yang lebih baru dari waktu ini (ms)
     *
     * @return array{dari: int, sampai: int, bucket: int, baris: list<array>}
     */
    public function data(string $rentang, int $sejak = 0): array
    {
        [$lama, $bucket] = self::RENTANG[$rentang];
        $now      = time();
        $interval = max(1, (int) $this->d['polling_interval']);
        $deviceId = (int) $this->d['id'];
        $w        = static fn (int $t) => Waktu::format('Y-m-d H:i:s', $t);

        if ($rentang === 'live') {
            $baris = $this->live($now - $lama, $interval, $sejak);
            $now   = time(); // membaca perangkat bisa makan waktu

            return ['dari' => ($now - $lama) * 1000, 'sampai' => $now * 1000, 'bucket' => 6, 'baris' => $baris];
        }
        if ($rentang === '24h') {
            $sampai = intdiv($now, $bucket) * $bucket; // hanya 5 menit yang sudah selesai
            $dari   = $sampai - $lama;
            $isi    = $this->m->mentah($this->isPort, $this->id(), $w($dari), $w($sampai), $bucket);
            $putus  = $this->isPort ? $this->m->mentah(false, $deviceId, $w($dari), $w($sampai), $bucket) : [];
        } else {
            $skala  = $rentang === '30d' ? Rekap::JAM : Rekap::HARI;
            $sampai = $now;
            $dari   = $now - $lama;
            $isi    = $this->m->rekap($this->isPort, $this->id(), $skala, $w($dari));
            $putus  = $this->isPort ? $this->m->rekap(false, $deviceId, $skala, $w($dari)) : [];
        }

        $mulai = Waktu::detik($this->sejak());
        $putus = array_filter($putus, static fn ($r) => (int) $r['snmp_down'] > 0);
        $waktu = array_unique(array_merge(array_keys($isi), array_keys($putus)));
        rsort($waktu, SORT_NUMERIC);
        $baris = [];
        foreach ($waktu as $t) {
            if ($t + $bucket <= $mulai) {
                continue;
            }
            $r      = $isi[$t] ?? [];
            $nData  = (int) ($r['sampel'] ?? 0);
            $nPutus = (int) ($putus[$t]['snmp_down'] ?? 0);
            $n      = $nData + $nPutus;
            if ($this->isPort && $r) {
                $r['total_avg'] = $r['rx_avg'] + $r['tx_avg'];
            }
            $baris[] = [
                $t * 1000,
                $this->tampil($r, '_avg'),
                round(((int) ($r[$this->kolomDown()] ?? 0) + $nPutus) / $n * 100, 2),
                round(min(100, $n * $interval / $bucket * 100), 2),
                min($bucket, $nData * $interval),
            ];
        }

        return ['dari' => $dari * 1000, 'sampai' => $sampai * 1000, 'bucket' => $bucket, 'baris' => $baris];
    }

    /**
     * Data per detik (dibaca langsung dari perangkat lewat PerDetik), terbaru dulu. Uptime tetap satu baris per polling.
     * Downtime mengikuti hasil polling terakhir: satu paket yang hilang belum berarti down.
     */
    private function live(int $dari, int $interval, int $sejak): array
    {
        $polling = [];
        $polling = Basis::semua(
            'SELECT * FROM d_device_nms_metric WHERE device_id = ? AND checked_at >= ? ORDER BY checked_at',
            [(int) $this->d['id'], max(Waktu::format('Y-m-d H:i:s', $dari - 3 * $interval), $this->sejak())]
        );
        $status = $baris = []; // status = [waktu (ms), down] tiap polling
        $total  = null;        // RAM terpasang, untuk Available Memory
        foreach ($polling as $r) {
            $t        = Waktu::detik($r['checked_at']) * 1000;
            $down     = $this->jenis === 'ping' ? $r['ping_status'] !== 'Up' : ! (int) $r['snmp_ok'];
            $status[] = [$t, $down];
            $total    = $r['memory_total'] ?? $total;
            if ($this->jenis === 'uptime' || ($down && $this->jenis !== 'ping')) {
                $baris[] = [$t, $down ? [] : self::nilaiNms($r)];
            }
        }

        if ($this->jenis !== 'uptime') {
            $x = PerDetik::ambil($this->d, $this->if, ! $this->isPort, $sejak);
            foreach ($x[$this->isPort ? 'traffic' : 'metrik'] as $p) {
                if ($this->isPort) {
                    $baris[] = [$p[0], self::nilaiPort($p[1], $p[2])];
                    continue;
                }
                $n = ['ping' => $p[1], 'loss' => $p[2], 'cpu' => $p[3], 'mem' => $p[4] === null ? null : 100 - $p[4]];
                $n['free'] = $n['mem'] === null || $total === null ? null : $total * $n['mem'] / 100;
                if ($this->jenis === 'ping' || $n[$this->jenis === 'cpu' ? 'cpu' : 'mem'] !== null) {
                    $baris[] = [$p[0], $n];
                }
            }
        }
        usort($baris, static fn ($a, $b) => $a[0] <=> $b[0]);

        $hasil = [];
        $lalu  = $sejak ?: null;
        $k     = -1;
        foreach ($baris as [$t, $nilai]) {
            if ($t <= $sejak || $t < $dari * 1000) {
                continue;
            }
            while (isset($status[$k + 1]) && $status[$k + 1][0] <= $t) {
                $k++;
            }
            // volume = kecepatan x jarak ke baris sebelumnya
            $detik   = $lalu ? max(1, min($interval * 3, (int) round(($t - $lalu) / 1000))) : 1;
            $hasil[] = [$t, $this->tampil($nilai), $k >= 0 && $status[$k][1] ? 100 : 0, 100, $detik];
            $lalu    = $t;
        }

        return array_reverse($hasil);
    }

    // ===================== LAPORAN HISTORY (LaporanSensor) =====================

    /** Baca perangkat sekali untuk data per detik; kembalikan pesan kalau gagal. Uptime cukup dari polling biasa. */
    public function bacaPerDetik(): ?string
    {
        return $this->jenis === 'uptime' ? null : PerDetik::ambil($this->d, $this->if, ! $this->isPort, time() * 1000)['pesan'];
    }

    /** Data sejak $dari tersedia tiap polling (0), per jam (3600), atau tinggal per hari (86400). */
    public function langkah(int $dari): int
    {
        $umur = time() - $dari;

        return match (true) {
            $umur <= $this->hariRinci() * 86400 + 3600 => 0,
            $umur <= 31 * 86400 + 3600 => 3600,
            default => 86400,
        };
    }

    /**
     * Isi riwayat pada [dari, sampai), urut waktu, dalam satuan tampilan:
     * [detik, jumlah sampel, jumlah down, bobot rata-rata, [kanal => rata-rata], [kanal => minimum], [kanal => maksimum]].
     * Satu polling = satu butir; minimum & maksimum kosong berarti sama dengan nilainya.
     */
    public function butir(int $dari, int $sampai, bool $perDetik, int $langkah): iterable
    {
        $kanal = array_keys(self::KANAL[$this->jenis]);
        if ($perDetik) {
            foreach (array_reverse($this->live($dari, max(1, (int) $this->d['polling_interval']), 0)) as [$t, $nilai, $down]) {
                yield [intdiv($t, 1000), 1, $down ? 1 : 0, 1, array_combine($kanal, $nilai), [], []];
            }

            return;
        }

        $w     = static fn (int $t) => Waktu::format('Y-m-d H:i:s', $t);
        $mulai = max($w($dari), $this->sejak());
        if ($langkah) {
            $skala = $langkah === 3600 ? Rekap::JAM : Rekap::HARI;
            $isi   = $this->m->rekap($this->isPort, $this->id(), $skala, $w($dari));
            // device tidak membalas SNMP = interface-nya tidak terbaca, dihitung down juga
            $putus = $this->isPort ? array_filter($this->m->rekap(false, (int) $this->d['id'], $skala, $mulai), static fn ($r) => (int) $r['snmp_down'] > 0) : [];
            $waktu = array_unique(array_merge(array_keys($isi), array_keys($putus)));
            sort($waktu, SORT_NUMERIC);
            foreach ($waktu as $t) {
                if ($t >= $sampai) {
                    break;
                }
                $r    = $isi[$t] ?? [];
                $n    = (int) ($r['sampel'] ?? 0);
                $mati = (int) ($r[$this->kolomDown()] ?? 0);
                $gagal = (int) ($putus[$t]['snmp_down'] ?? 0);
                if ($this->isPort && $r) {
                    $r['total_avg'] = $r['rx_avg'] + $r['tx_avg'];
                }
                yield [
                    $t, $n + $gagal, $mati + $gagal, max(1, $this->isPort ? $n : $n - $mati),
                    array_combine($kanal, $this->tampil($r, '_avg')), array_combine($kanal, $this->tampil($r, '_min')), array_combine($kanal, $this->tampil($r, '_max')),
                ];
            }
            // jam yang belum direkap, diringkas per $langkah juga
            $belum = $this->m->batasRekap();
            if ($belum === null || $belum < $mulai) {
                $belum = $mulai;
            }
            yield from self::ringkas($this->mentah($belum, $w($sampai)), $langkah);

            return;
        }
        yield from $this->mentah($mulai, $w($sampai));
    }

    /** Butir tiap polling langsung dari tabel riwayat. */
    private function mentah(string $dari, string $sampai): iterable
    {
        $kanal = array_keys(self::KANAL[$this->jenis]);
        $baca  = static fn (string $tabel) => DB::table($tabel)->where('checked_at', '>=', $dari)->where('checked_at', '<', $sampai)->orderBy('checked_at');
        $isi   = fn (array $nilai) => array_combine($kanal, $this->tampil($nilai));

        if (! $this->isPort) {
            foreach ($baca('d_device_nms_metric')->where('device_id', $this->id())->cursor() as $r) {
                $r    = (array) $r;
                $down = $this->jenis === 'ping' ? $r['ping_status'] !== 'Up' : ! (int) $r['snmp_ok'];
                yield [Waktu::detik($r['checked_at']), 1, $down ? 1 : 0, 1, $isi(self::nilaiNms($r)), [], []];
            }

            return;
        }

        $putus = $baca('d_device_nms_metric')->where('device_id', (int) $this->d['id'])->where('snmp_ok', 0)->pluck('checked_at')->all();
        $k     = 0;
        $tak   = fn (string $t) => [Waktu::detik($t), 1, 1, 1, array_fill_keys($kanal, null), [], []];
        foreach ($baca(Antarmuka::TABEL_TRAFFIC)->where('interface_id', $this->id())->select(['checked_at', 'rx_bps', 'tx_bps', 'down'])->cursor() as $r) {
            for (; isset($putus[$k]) && $putus[$k] < $r->checked_at; $k++) {
                yield $tak($putus[$k]);
            }
            yield [Waktu::detik($r->checked_at), 1, (int) $r->down ? 1 : 0, 1, $isi(self::nilaiPort($r->rx_bps, $r->tx_bps)), [], []];
        }
        for (; isset($putus[$k]); $k++) {
            yield $tak($putus[$k]);
        }
    }

    /** Gabungkan butir polling menjadi satu butir per jam / per hari, sebentuk dengan rekap. */
    private static function ringkas(iterable $butir, int $langkah): iterable
    {
        $x = null;
        foreach ($butir as [$t, $n, $down, , $avg]) {
            $awal = Waktu::detik(Waktu::format($langkah === 3600 ? 'Y-m-d H:00:00' : 'Y-m-d 00:00:00', $t));
            if ($x !== null && $x[0] !== $awal) {
                yield $x;
                $x = null;
            }
            $x ??= [$awal, 0, 0, 0, [], [], []];
            $berat = array_filter($avg, static fn ($v) => $v !== null) ? 1 : 0;
            $x[1] += $n;
            $x[2] += $down;
            foreach ($avg as $k => $v) {
                if ($v !== null) {
                    $x[4][$k] = (($x[4][$k] ?? 0) * $x[3] + $v) / ($x[3] + 1);
                    $x[5][$k] = min($x[5][$k] ?? $v, $v);
                    $x[6][$k] = max($x[6][$k] ?? $v, $v);
                }
            }
            $x[3] += $berat;
        }
        if ($x !== null) {
            yield $x;
        }
    }
}
