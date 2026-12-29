<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Data NetMon ZTE: akun SSH, isi terakhir tiap PON, nama pelanggan, riwayat Rx, dan sinkron otomatis.
 * Device OLT-nya diambil dari Device Monitoring.
 */
class Olt
{
    /** Jarak antar sinkron (menit), diukur dari waktu mulainya. */
    public const INTERVAL_MENIT = 5;

    /** Batas satu kali sinkron semua OLT (detik), supaya tidak bertumpuk dengan berikutnya. */
    private const BATAS_DETIK = 240;

    /** Nama pelanggan dibaca ulang oleh sinkron setelah sekian menit (satu perintah per ONU, jadi jangan terlalu sering). */
    public const NAMA_MENIT = 180;

    /** Riwayat Rx tiap sinkron disimpan 7 hari, setelah itu satu catatan per jam sampai 30 hari. */
    private const RINCI_HARI = 7;

    private const SIMPAN_HARI = 30;

    /** Rentang grafik riwayat: kode => [label, detik]. 5 menit dibaca langsung dari OLT. */
    public const RENTANG = [
        '5m' => ['5 Menit', 300],
        '1h' => ['1 Jam', 3600],
        '6h' => ['6 Jam', 21600],
        '24h' => ['24 Jam', 86400],
        '7d' => ['7 Hari', 604800],
        '30d' => ['30 Hari', 2592000],
    ];

    public static function olt(array $d): bool
    {
        return strtoupper((string) $d['device_group']) === 'OLT' || preg_match('/olt|zte/i', (string) $d['vendor']) === 1;
    }

    /** @return list<array<string, mixed>> */
    public static function semua(): array
    {
        return array_values(array_filter(Perangkat::semua(), self::olt(...)));
    }

    // ================= AKUN SSH =================

    public static function akun(int $device): ?array
    {
        return Basis::satu('SELECT * FROM d_olt_ssh WHERE device_id = ?', [$device]);
    }

    private static function buka(string $host, int $port, string $user, string $sandi): OltSsh
    {
        return app()->make(OltSsh::class, compact('host', 'port', 'user', 'sandi'));
    }

    /** Sesi SSH yang sudah login memakai akun tersimpan. */
    public static function masuk(array $d, array $akun): OltSsh
    {
        $ssh = self::buka($akun['ssh_host'] ?: $d['ip_address'], (int) $akun['ssh_port'], $akun['ssh_user'], Perangkat::dekripsi($akun['ssh_password']));
        $ssh->login($akun['host_key']);

        return $ssh;
    }

    /** Coba login dulu; hanya akun yang berhasil yang disimpan. $sandi kosong = tetap pakai yang tersimpan. */
    public static function simpanAkun(array $d, string $user, string $sandi, string $host, int $port): void
    {
        $lama = self::akun((int) $d['id']);
        $alamat = $host !== '' ? $host : $d['ip_address'];
        $pakaiLama = $sandi === '';
        if ($pakaiLama) {
            // Password lama hanya untuk tujuan yang sama persis, supaya tidak bisa dikirim ke server lain.
            if (! $lama || ($lama['ssh_host'] ?: $d['ip_address']) !== $alamat || (int) $lama['ssh_port'] !== $port || $lama['ssh_user'] !== $user) {
                throw new RuntimeException($lama ? __('Host, port, atau username berubah: ketik ulang password SSH.') : __('Password SSH wajib diisi.'));
            }
            $sandi = Perangkat::dekripsi($lama['ssh_password']);
        }

        $ssh = self::buka($alamat, $port, $user, $sandi);
        try {
            $sidik = $ssh->sidik();
            if ($pakaiLama && $sidik !== $lama['host_key']) {
                throw new RuntimeException(__('Kunci server SSH berubah: ketik ulang password SSH.'));
            }
            $ssh->tutup();
            $ssh->login($sidik);
        } finally {
            $ssh->tutup();
        }

        $kini = Waktu::format('Y-m-d H:i:s');
        DB::table('d_olt_ssh')->updateOrInsert(['device_id' => $d['id']], [
            'ssh_host' => $host !== '' ? $host : null, 'ssh_port' => $port, 'ssh_user' => $user,
            'ssh_password' => Perangkat::enkripsi($sandi), 'host_key' => $sidik, 'updated_at' => $kini,
        ] + ($lama ? [] : ['created_at' => $kini]));
    }

    // ================= ISI PON =================

    /** Simpan Rx satu PON. ONU yang sudah tidak ada dihapus, kecuali bacaannya kosong (mungkin gagal terbaca). */
    public static function simpanRx(int $device, string $pon, array $bacaan, bool $riwayat): void
    {
        if (! $bacaan) {
            return;
        }
        $kini = Waktu::format('Y-m-d H:i:s');
        $baris = array_map(fn ($b) => [
            'device_id' => $device, 'pon' => $pon, 'onu' => $pon.':'.$b['onu'], 'rx' => $b['rx'], 'rx_teks' => mb_substr($b['teks'], 0, 30), 'rx_at' => $kini,
        ], $bacaan);
        DB::table('d_olt_onu')->upsert($baris, ['device_id', 'onu'], ['pon', 'rx', 'rx_teks', 'rx_at']);
        DB::table('d_olt_onu')->where(['device_id' => $device, 'pon' => $pon])->whereNotIn('onu', array_column($baris, 'onu'))->delete();
        if ($riwayat) {
            DB::table('d_olt_onu_rx_log')->insert(array_map(fn ($b) => ['device_id' => $device, 'onu' => $b['onu'], 'rx' => $b['rx'], 'created_at' => $kini], $baris));
        }
    }

    /**
     * ONU satu PON, urut nomornya. nama null = belum pernah dibaca; basi = namanya perlu dibaca ulang (lebih tua dari $namaMenit).
     *
     * @return list<array{id: string, rx: float|null, teks: string, mutu: string, nama: string|null, basi: bool}>
     */
    public static function isiPon(int $device, string $pon, int $namaMenit): array
    {
        $batas = Waktu::format('Y-m-d H:i:s', time() - $namaMenit * 60);

        return DB::table('d_olt_onu')->where(['device_id' => $device, 'pon' => $pon])->get()
            ->sortBy('onu', SORT_NATURAL)->values()
            ->map(function ($o) use ($batas) {
                $rx = $o->rx === null ? null : (float) $o->rx;

                return [
                    'id' => $o->onu, 'rx' => $rx, 'teks' => (string) $o->rx_teks, 'mutu' => OltGpon::mutu($rx),
                    'nama' => $o->nama_at === null ? null : (string) $o->nama,
                    'basi' => $o->nama_at === null || $o->nama_at < $batas,
                ];
            })->all();
    }

    public static function waktuPon(int $device, string $pon): ?string
    {
        return DB::table('d_olt_onu')->where(['device_id' => $device, 'pon' => $pon])->min('rx_at');
    }

    /**
     * Semua PON untuk pilihan di halaman: hasil sinkron + port gpon_olt-x/y/z yang terbaca lewat SNMP (termasuk yang belum ada ONU-nya).
     *
     * @return list<array{pon: string, onu: int|null, masalah: int, na: int, mati: bool}> onu null = belum pernah disinkron
     */
    public static function ringkasPon(int $device): array
    {
        $hasil = [];
        $baris = Basis::semua('SELECT pon, COUNT(*) onu, SUM(CASE WHEN rx IS NULL THEN 1 ELSE 0 END) na, SUM(CASE WHEN rx >= -8 OR rx < -25 THEN 1 ELSE 0 END) masalah
            FROM d_olt_onu WHERE device_id = ? GROUP BY pon', [$device]);
        foreach ($baris as $b) {
            $hasil[$b['pon']] = ['pon' => $b['pon'], 'onu' => (int) $b['onu'], 'masalah' => (int) $b['masalah'], 'na' => (int) $b['na'], 'mati' => false];
        }
        $sudah = $hasil !== [];
        foreach (DB::table('d_device_interface')->where('device_id', $device)->where('if_name', 'like', 'gpon_olt-%')->pluck('oper_status', 'if_name') as $nama => $oper) {
            $pon = substr($nama, 9);
            if (OltGpon::portValid($pon)) {
                $hasil[$pon] ??= ['pon' => $pon, 'onu' => $sudah ? 0 : null, 'masalah' => 0, 'na' => 0, 'mati' => false];
                $hasil[$pon]['mati'] = (int) $oper === 2;
            }
        }
        uksort($hasil, strnatcmp(...));

        return array_values($hasil);
    }

    // ================= NAMA PELANGGAN =================

    /**
     * @param  list<string>  $onu
     * @return array<string, array{nama: string, sn: string}> hanya yang terbaca
     */
    public static function bacaNama(OltSsh $ssh, array $onu, float $batasDetik): array
    {
        $hasil = [];
        foreach ($ssh->jalankan(array_map(OltGpon::cmdDetail(...), $onu), $batasDetik) as $i => $teks) {
            $info = OltGpon::parseDetail($teks);
            if (isset($info['name']) || isset($info['sn'])) {
                $hasil[$onu[$i]] = ['nama' => mb_substr($info['name'] ?? '', 0, 255), 'sn' => mb_substr($info['sn'] ?? '', 0, 64)];
            }
        }

        return $hasil;
    }

    /** Hanya mengisi ONU yang masih tercatat, jadi ONU yang baru saja dicabut tidak muncul lagi. */
    public static function simpanNama(int $device, array $nama): void
    {
        $kini = Waktu::format('Y-m-d H:i:s');
        foreach ($nama as $onu => $isi) {
            DB::table('d_olt_onu')->where(['device_id' => $device, 'onu' => $onu])->update($isi + ['nama_at' => $kini]);
        }
    }

    // ================= RIWAYAT =================

    /**
     * titik = [detik unix, rata-rata Rx], paling banyak sekitar 360; angka = [terakhir, rata-rata, terendah, tertinggi] dan jumlah = banyaknya bacaan aslinya.
     *
     * @return array{titik: list<array{0: int, 1: float|null}>, angka: list<float|null>, jumlah: int}
     */
    public static function riwayat(int $device, string $onu, int $detik): array
    {
        $lebar = max(self::INTERVAL_MENIT * 60, (int) ceil($detik / 360));
        $titik = [];
        $baris = DB::table('d_olt_onu_rx_log')->where(['device_id' => $device, 'onu' => $onu])->where('created_at', '>=', Waktu::format('Y-m-d H:i:s', time() - $detik))
            ->orderBy('created_at')->get(['created_at', 'rx']);
        foreach ($baris as $b) {
            $t = Waktu::detik($b->created_at);
            $titik[intdiv($t, $lebar)][] = [$t, $b->rx === null ? null : (float) $b->rx];
        }

        $semua = $baris->pluck('rx')->reject(fn ($v) => $v === null)->map(fn ($v) => (float) $v);

        return [
            'titik' => array_values(array_map(function (array $isi) {
                $rx = array_filter(array_column($isi, 1), fn ($v) => $v !== null);

                return [end($isi)[0], $rx ? round(array_sum($rx) / count($rx), 2) : null];
            }, $titik)),
            'angka' => [$semua->last(), $semua->avg(), $semua->min(), $semua->max()],
            'jumlah' => $semua->count(),
        ];
    }

    // ================= SINKRON OTOMATIS =================

    private static function kunci(): string
    {
        return 'olt_'.DB::getDatabaseName();
    }

    public static function ambilGiliran(): bool
    {
        return (int) DB::scalar('SELECT GET_LOCK(?, 0)', [self::kunci()]) === 1;
    }

    public static function lepasGiliran(): void
    {
        DB::scalar('SELECT RELEASE_LOCK(?)', [self::kunci()]);
    }

    /**
     * OLT yang punya akun SSH dan sudah waktunya disinkron. Dilebihkan 15 detik supaya jadwalnya tidak bergeser.
     *
     * @return list<array{0: array, 1: array}> [device, akun]
     */
    public static function jatuhTempo(bool $paksa = false): array
    {
        $akun = collect(Basis::larik(DB::table('d_olt_ssh')->get()))->keyBy('device_id');
        if ($akun->isEmpty()) {
            return [];
        }
        $batas = Waktu::format('Y-m-d H:i:s', time() - self::INTERVAL_MENIT * 60 + 15);
        $mulai = DB::table('d_olt_sync')->pluck('mulai', 'device_id');

        return collect(self::semua())
            ->filter(fn ($d) => $akun->has($d['id']) && ($paksa || ($mulai[$d['id']] ?? '') < $batas))
            ->sortBy(fn ($d) => $mulai[$d['id']] ?? '')
            ->map(fn ($d) => [$d, $akun[$d['id']]])->values()->all();
    }

    /** Jalankan sinkron sebagai proses terpisah, supaya polling SNMP dan halaman tidak ikut menunggu. */
    public static function bangunkan(): void
    {
        $php = config('pemantauan.php');
        if (! config('pemantauan.zte') || DB::getDriverName() !== 'mysql' || PHP_OS_FAMILY !== 'Windows' || ! is_file($php) || ! self::jatuhTempo()
            || (int) DB::scalar('SELECT IS_FREE_LOCK(?)', [self::kunci()]) !== 1) {
            return;
        }
        pclose(popen(sprintf('start "" /B "%s" "%s" pantau:zte > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }

    /** @param callable(string): void $tulis */
    public static function sinkron(bool $paksa, callable $tulis): void
    {
        $batas = microtime(true) + self::BATAS_DETIK;
        foreach (self::jatuhTempo($paksa) as [$d, $akun]) {
            if (microtime(true) > $batas - 15) {
                break; // sisanya di sinkron berikutnya
            }
            self::sinkronSatu($d, $akun, $batas, $tulis);
        }
        self::bersihkan();
    }

    private static function sinkronSatu(array $d, array $akun, float $batas, callable $tulis): void
    {
        $id = (int) $d['id'];
        $mulai = microtime(true);
        $sisa = fn () => max(5.0, $batas - microtime(true));
        $hasil = ['jumlah_pon' => 0, 'jumlah_onu' => 0, 'nama_dibaca' => 0, 'ok' => false, 'pesan' => null];
        $ssh = null;
        try {
            DB::table('d_olt_sync')->updateOrInsert(['device_id' => $id], ['mulai' => Waktu::format('Y-m-d H:i:s')]);
            $ssh = self::masuk($d, $akun);

            $semua = OltGpon::parsePorts($ssh->jalankan([OltGpon::cmdPorts()], $sisa())[0] ?? '');
            if (! $semua) {
                $semua = DB::table('d_olt_onu')->where('device_id', $id)->distinct()->pluck('pon')->all();
            }
            foreach ($semua as $pon) {
                if (microtime(true) > $batas - 5) {
                    break;
                }
                $bacaan = OltGpon::parseRxPower($ssh->jalankan([OltGpon::cmdRxPower($pon)], $sisa())[0] ?? '');
                self::simpanRx($id, $pon, $bacaan, true);
                $hasil['jumlah_pon']++;
                $hasil['jumlah_onu'] += count($bacaan);
            }

            // Nama: yang belum pernah dibaca lebih dulu, lalu yang paling lama.
            $perlu = DB::table('d_olt_onu')->where('device_id', $id)
                ->where(fn ($q) => $q->whereNull('nama_at')->orWhere('nama_at', '<', Waktu::format('Y-m-d H:i:s', time() - self::NAMA_MENIT * 60)))
                ->orderByRaw('nama_at IS NOT NULL')->orderBy('nama_at')->orderBy('id')->pluck('onu')->all();
            foreach (array_chunk($perlu, 50) as $bagian) {
                if (microtime(true) > $batas - 8) {
                    break;
                }
                $nama = self::bacaNama($ssh, $bagian, $sisa());
                self::simpanNama($id, $nama);
                $hasil['nama_dibaca'] += count($nama);
            }
            $hasil['ok'] = $hasil['jumlah_onu'] > 0;
            $hasil['pesan'] = $hasil['ok'] ? null : 'Tidak ada ONU yang terbaca dari OLT.';
        } catch (Throwable $e) {
            $hasil['pesan'] = mb_substr($e->getMessage(), 0, 480);
        } finally {
            $ssh?->tutup();
        }
        DB::table('d_olt_sync')->where('device_id', $id)->update($hasil + ['selesai' => Waktu::format('Y-m-d H:i:s'), 'durasi_detik' => round(microtime(true) - $mulai, 1)]);
        $tulis(trim(sprintf('%s: %s, %d PON, %d ONU, %d nama, %.0f detik. %s', $d['hostname'], $hasil['ok'] ? 'OK' : 'GAGAL', $hasil['jumlah_pon'], $hasil['jumlah_onu'], $hasil['nama_dibaca'], microtime(true) - $mulai, $hasil['pesan'])));
    }

    /** Sekali per jam: riwayat lewat 30 hari dibuang, yang lewat 7 hari disisakan satu per jam. */
    private static function bersihkan(): void
    {
        if (! cache()->add('olt_bersih', 1, 3600)) {
            return;
        }
        $log = fn () => DB::table('d_olt_onu_rx_log');
        $lewat = fn (int $hari) => Waktu::format('Y-m-d H:i:s', time() - $hari * 86400);
        $log()->where('created_at', '<', $lewat(self::SIMPAN_HARI))->delete();
        $log()->whereNotIn('device_id', DB::table(Perangkat::TABEL)->select('id'))->delete();
        if (DB::getDriverName() === 'mysql') {
            // Sinkron tiap 5 menit, jadi selalu ada yang jatuh di 5 menit pertama tiap jam. Hanya jendela yang baru lewat 7 hari, supaya ringan.
            $log()->whereBetween('created_at', [$lewat(self::RINCI_HARI + 2), $lewat(self::RINCI_HARI)])->whereRaw('MINUTE(created_at) >= ?', [self::INTERVAL_MENIT])->delete();
        }
    }
}
