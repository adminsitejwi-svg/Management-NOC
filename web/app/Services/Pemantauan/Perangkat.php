<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Data perangkat + polling SNMP v2c. Perubahan status dicatat di d_device_monitoring_log. */
class Perangkat
{
    public const TABEL = 'd_device_monitoring';

    /** Pilihan Vendor & Device Group; selain ini diisi sendiri lewat pilihan "Other". */
    public const VENDOR = ['Cisco', 'Juniper', 'Mikrotik', 'ZTE'];

    public const DEVICE_GROUP = ['Backbone', 'Firewall', 'OLT', 'Router', 'Server', 'Switch'];

    public const SNMP_VERSION = ['v2c' => 'SNMP v2c', 'v3' => 'SNMP v3 (credentials setup pending)'];

    /** Batas polling interval (detik). */
    public const INTERVAL_MIN = 10;

    public const INTERVAL_MAX = 86400;

    /** @return list<array<string, mixed>> */
    public static function semua(): array
    {
        return Basis::larik(DB::table(self::TABEL)->orderBy('hostname')->get());
    }

    public static function cari(int $id): ?array
    {
        $d = DB::table(self::TABEL)->find($id);

        return $d ? (array) $d : null;
    }

    /** Diulang bila bertabrakan dengan polling yang sedang menyimpan data device yang sama (deadlock). */
    public static function hapus(int $id): void
    {
        DB::transaction(function () use ($id) {
            Alert::hapusDevice($id);
            foreach ([Antarmuka::TABEL_TRAFFIC, 'd_device_interface', 'd_device_nms_metric', 'd_device_interface_rekap', 'd_device_nms_rekap', 'd_device_monitoring_log'] as $tabel) {
                DB::table($tabel)->where('device_id', $id)->delete();
            }
            DB::table(self::TABEL)->delete($id);
        }, 5);
    }

    public static function enkripsi(string $polos): string
    {
        return Crypt::encryptString($polos);
    }

    public static function dekripsi(?string $simpan): string
    {
        try {
            return $simpan ? Crypt::decryptString($simpan) : '';
        } catch (Throwable) {
            return '';
        }
    }

    /** Up / Down / Unknown, atau alasan tidak di-polling (Monitoring Off, SNMP Off, v3 Pending). */
    public static function statusTampil(array $d): string
    {
        return match (true) {
            ! $d['monitoring_enabled'] => 'Monitoring Off',
            ! $d['snmp_enabled'] => 'SNMP Off',
            $d['snmp_version'] !== 'v2c' => 'v3 Pending',
            in_array($d['status'], ['Up', 'Down'], true) => $d['status'],
            default => 'Unknown',
        };
    }

    public static function bisaPoll(array $d): bool
    {
        return $d['snmp_enabled'] && $d['snmp_version'] === 'v2c';
    }

    /** SNMP GET ke perangkat tanpa menyimpan. */
    public static function cekSnmp(string $ip, int $port, string $community, float $timeout = 2.0): array
    {
        return (new SnmpKlien($ip, $community, $port, $timeout, 1))->get(SnmpKlien::OID_SISTEM);
    }

    /**
     * Coba setiap community di config/pemantauan.php; berhenti di yang pertama membalas.
     *
     * @return array{urutan: int|null, hasil: array} urutan null = tidak ada yang membalas
     */
    public static function cariCommunity(string $ip, int $port, float $timeout = 1.5): array
    {
        $hasil = ['ok' => false, 'error' => 'Daftar community di web/.env (SNMP_COMMUNITY) masih kosong.'];
        foreach (config('pemantauan.community') as $urutan => $c) {
            $hasil = (new SnmpKlien($ip, $c, $port, $timeout, 0))->get(SnmpKlien::OID_SISTEM);
            if ($hasil['ok']) {
                return compact('urutan', 'hasil');
            }
        }

        return ['urutan' => null, 'hasil' => $hasil];
    }

    /** Polling satu device: status SNMP, ping, CPU, memory, lalu semua interface. Mengembalikan baris terbaru. */
    public static function poll(array $d, float $timeout = 2.0): array
    {
        $community = self::dekripsi($d['snmp_community']);
        $hasil = self::cekSnmp($d['ip_address'], (int) $d['snmp_port'], $community, $timeout);
        self::simpanHasil($d, $hasil);

        // Ping tetap dicatat walau SNMP tidak membalas, supaya packet loss terlihat.
        $langkah = ['metrik' => fn () => Metrik::pollDevice($d, $hasil, $community, max(2.0, $timeout))];
        if ($hasil['ok']) {
            $langkah['interface'] = fn () => Antarmuka::pollDevice($d, $community, max(2.0, $timeout));
        }
        $langkah['alert'] = fn () => Alert::periksa($d);
        foreach ($langkah as $nama => $jalankan) {
            try {
                $x = $jalankan();
                if ($nama === 'interface' && ! $x['ok'] && cache()->add('interface_gagal_'.$d['id'], 1, 3600)) {
                    Log::warning("Interface {$d['hostname']} tidak terbaca: {$x['error']}");
                }
            } catch (Throwable $e) {
                Log::error("Polling {$nama} {$d['hostname']}: {$e->getMessage()}");
            }
        }

        return self::cari((int) $d['id']) ?? $d;
    }

    /** Device yang sudah waktunya di-polling, yang paling lama menunggu lebih dulu. Yang community-nya belum diisi dilewati. */
    public static function jatuhTempo(): array
    {
        $kini = time();
        $daftar = Basis::larik(DB::table(self::TABEL)->where(['monitoring_enabled' => 1, 'snmp_enabled' => 1, 'snmp_version' => 'v2c'])->whereNotNull('snmp_community')->orderBy('last_poll')->get());

        return array_values(array_filter($daftar, fn ($d) => ! $d['last_poll'] || Waktu::detik($d['last_poll']) + $d['polling_interval'] <= $kini));
    }

    /** @return int jumlah device yang di-polling */
    public static function pollJatuhTempo(): int
    {
        $daftar = self::jatuhTempo();
        foreach ($daftar as $d) {
            // Bisa saja baru diubah atau dihapus selama device sebelumnya dibaca.
            if ($d = self::cari((int) $d['id'])) {
                self::poll($d, 1.5);
            }
        }

        (new Rekap)->jalankan();
        self::bersihkan();

        return count($daftar);
    }

    /** Riwayat yang lewat masa simpannya dihapus sekali per jam. */
    public static function bersihkan(): void
    {
        if (! cache()->add('pemantauan_bersih', 1, 3600)) {
            return;
        }
        foreach ([Antarmuka::TABEL_TRAFFIC => Antarmuka::RETENSI_HARI, 'd_device_nms_metric' => Metrik::RETENSI_HARI] as $tabel => $hari) {
            DB::table($tabel)->where('checked_at', '<', Waktu::format('Y-m-d H:i:s', time() - $hari * 86400))->delete();
        }
    }

    // ================= POLLING DI BELAKANG LAYAR =================

    private static function kunci(): string
    {
        return 'pemantauan_'.DB::getDatabaseName();
    }

    /** Hanya satu proses polling dalam satu waktu. Kuncinya lepas sendiri bila proses itu mati. */
    public static function ambilGiliran(): bool
    {
        return (int) DB::scalar('SELECT GET_LOCK(?, 0)', [self::kunci()]) === 1;
    }

    /** Kunci hilang tanpa galat apa pun kalau Laravel menyambung ulang ke MySQL (koneksi baru tidak membawa kunci lama). */
    public static function punyaGiliran(): bool
    {
        return (int) DB::scalar('SELECT IS_USED_LOCK(?) = CONNECTION_ID()', [self::kunci()]) === 1;
    }

    public static function lepasGiliran(): void
    {
        DB::scalar('SELECT RELEASE_LOCK(?)', [self::kunci()]);
    }

    /**
     * Dipanggil halaman yang terbuka: kalau jendela "Pemantauan SNMP" tidak berjalan, polling dijalankan
     * sebagai proses terpisah supaya halaman tidak menunggu perangkat.
     */
    public static function bangunkan(): void
    {
        $php = config('pemantauan.php');
        if (DB::getDriverName() !== 'mysql' || PHP_OS_FAMILY !== 'Windows' || ! is_file($php) || ! self::jatuhTempo()
            || (int) DB::scalar('SELECT IS_FREE_LOCK(?)', [self::kunci()]) !== 1) {
            return;
        }
        pclose(popen(sprintf('start "" /B "%s" "%s" pantau:jaringan --sekali > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }

    /** Simpan hasil polling + catat perubahan status. */
    private static function simpanHasil(array $d, array $hasil): void
    {
        $sekarang = Waktu::format('Y-m-d H:i:s');
        $status = $hasil['ok'] ? 'Up' : 'Down';
        $v = $hasil['nilai'];
        $teks = fn ($x, int $maks = 255) => is_string($x) && $x !== '' ? mb_substr(mb_convert_encoding($x, 'UTF-8', 'UTF-8'), 0, $maks) : null;
        $angka = fn ($x) => is_int($x) ? $x : null;

        $data = [
            'status' => $status,
            'response_ms' => $hasil['ms'],
            'last_poll' => $sekarang,
            'last_error' => $hasil['ok'] ? null : mb_substr((string) $hasil['error'], 0, 255),
        ];
        if ($hasil['ok']) {
            $data += [
                'last_up' => $sekarang,
                'sys_name' => $teks($v['sysName'] ?? null),
                'sys_descr' => $teks($v['sysDescr'] ?? null, 2000),
                'sys_uptime' => $angka($v['sysUpTime'] ?? null),
                'sys_contact' => $teks($v['sysContact'] ?? null),
                'sys_location' => $teks($v['sysLocation'] ?? null),
                'if_number' => $angka($v['ifNumber'] ?? null),
            ];
        }
        DB::table(self::TABEL)->where('id', $d['id'])->update($data);

        if ($d['status'] !== $status) {
            DB::table('d_device_monitoring_log')->insert([
                'device_id' => $d['id'],
                'status' => $status,
                'pesan' => $hasil['ok'] ? 'SNMP membalas ('.$hasil['ms'].' ms)' : $data['last_error'],
                'created_at' => $sekarang,
            ]);
        }
    }
}
