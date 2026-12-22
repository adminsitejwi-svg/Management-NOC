<?php

namespace App\Services\Dude;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Throwable;

/** Salinan data The Dude untuk halaman web: storage/app/private/dude. Ditulis dude:pantau, dibaca DudeController. */
class Simpanan
{
    /** Sinkron berhenti sendiri kalau halamannya tidak dibuka selama ini (detik). */
    public const DIAM = 120;

    /** Tanpa ada yang membuka halamannya, cron tetap menyalin sekali tiap selang ini (detik), supaya datanya selalu siap. */
    public const SELANG = 300;

    private const KOLOM = ['waktu', 'lama', 'status', 'perangkat', 'layanan', 'peta'];

    public static function folder(string $nama = ''): string
    {
        return config('dude.folder').($nama === '' ? '' : '/'.$nama);
    }

    /** Ditulis ke file sementara lalu ditukar, jadi pembaca tidak pernah mendapat isi setengah jadi. */
    public static function tulis(string $nama, string $isi): void
    {
        File::ensureDirectoryExists(self::folder());
        $baru = self::folder($nama.'.baru');
        file_put_contents($baru, $isi);
        // Di Windows penukaran gagal sesaat kalau file lamanya sedang dibaca.
        for ($i = 0; ! @rename($baru, self::folder($nama)); $i++) {
            if ($i === 40) {
                throw new RuntimeException("File {$nama} tidak bisa ditulis.");
            }
            usleep(25_000);
        }
    }

    public static function isi(string $nama): ?string
    {
        $isi = @file_get_contents(self::folder($nama));

        return $isi === false ? null : $isi;
    }

    public static function data(string $nama): array
    {
        return json_decode(self::isi($nama) ?? '[]', true) ?: [];
    }

    public static function json(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $ubah */
    public static function catat(array $ubah): void
    {
        self::tulis('info.json', self::json(array_merge(self::data('info.json'), $ubah)));
    }

    // ---- Gangguan (Outages) ----

    public static function gangguan(): PDO
    {
        File::ensureDirectoryExists(self::folder());
        $db = new PDO('sqlite:'.self::folder('gangguan.db'), options: [PDO::ATTR_TIMEOUT => 10, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM]);
        $db->exec('CREATE TABLE IF NOT EXISTS gangguan (id INTEGER PRIMARY KEY, layanan INTEGER, perangkat INTEGER, peta INTEGER, waktu INTEGER, status INTEGER, lama INTEGER)');
        $db->exec('CREATE INDEX IF NOT EXISTS gangguan_waktu ON gangguan (waktu)');
        $db->exec('CREATE INDEX IF NOT EXISTS gangguan_perangkat ON gangguan (perangkat, waktu)');

        return $db;
    }

    /** @param iterable<array{int, list<mixed>}> $baris isi tabel outages */
    public static function simpanGangguan(iterable $baris, bool $semua): int
    {
        // Dibaca dulu sampai habis: kalau sambungan putus di tengah, data lama tetap utuh.
        $baris = is_array($baris) ? $baris : iterator_to_array($baris, false);
        $db = self::gangguan();
        $db->beginTransaction();
        if ($semua) {
            $db->exec('DELETE FROM gangguan');
        }
        $s = $db->prepare('INSERT OR REPLACE INTO gangguan VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($baris as [$id, $k]) {
            $s->execute([$id, $k[1], $k[2], $k[3], $k[4], $k[5], $k[6]]);
        }
        $db->commit();

        return count($baris);
    }

    /**
     * Kunci yang perlu dibaca ulang: gangguan baru, dan yang tercatat aktif padahal layanannya sudah tidak down.
     *
     * @param  array<int, array{int, int}>  $status
     * @return list<array{int, int}>|null null = belum ada data, baca semua
     */
    public static function rentangGangguan(array $status): ?array
    {
        $db = self::gangguan();
        $akhir = $db->query('SELECT MAX(id) FROM gangguan')->fetchColumn();
        if (! $akhir) {
            return null;
        }
        // Kunci = waktu << 32 | id layanan. Mundur 10 menit karena baris baru diubah lagi saat gangguannya selesai.
        $rentang = [[max(0, ($akhir >> 32) - 600) << 32, PHP_INT_MAX]];
        foreach ($db->query('SELECT id, layanan FROM gangguan WHERE status = 1') as [$id, $layanan]) {
            if (in_array($status[$layanan][0] ?? 0, [1, 4], true)) {
                $rentang[] = [$id, $id];
            }
        }

        return $rentang;
    }

    /**
     * @param  array{status?: int|string|null, perangkat?: ?list<int>, layanan?: int|string|null, urut?: string, naik?: bool}  $saring
     * @return array{int, list<list<int>>} [jumlah, baris: waktu, lama, status, perangkat, layanan, peta]
     */
    public static function cariGangguan(array $saring, int $mulai, int $banyak): array
    {
        $syarat = ['1'];
        foreach (['status', 'layanan'] as $k) {
            if (isset($saring[$k])) {
                $syarat[] = $k.' = '.(int) $saring[$k];
            }
        }
        if (isset($saring['perangkat'])) {
            $syarat[] = 'perangkat IN ('.implode(',', array_map(intval(...), $saring['perangkat'])).')';
        }
        $syarat = implode(' AND ', $syarat);
        // Gangguan yang masih aktif belum punya lama; dihitung dari waktu mulainya.
        $lama = 'CASE WHEN status = 1 THEN '.time().' - waktu ELSE lama END';
        $urut = in_array($saring['urut'] ?? '', self::KOLOM, true) ? $saring['urut'] : 'waktu';
        $urut = $urut === 'lama' ? $lama : $urut;
        $arah = ($saring['naik'] ?? false) ? 'ASC' : 'DESC';
        $db = self::gangguan();

        return [
            (int) $db->query("SELECT COUNT(*) FROM gangguan WHERE {$syarat}")->fetchColumn(),
            $db->query("SELECT waktu, {$lama}, status, perangkat, layanan, peta FROM gangguan WHERE {$syarat} ORDER BY {$urut} {$arah}, id {$arah} LIMIT {$banyak} OFFSET {$mulai}")->fetchAll(),
        ];
    }

    // ---- Proses di belakang layar ----

    private static function kunci(): string
    {
        return 'dude_'.DB::getDatabaseName();
    }

    public static function ambilGiliran(): bool
    {
        return DB::getDriverName() !== 'mysql' || (int) DB::scalar('SELECT GET_LOCK(?, 0)', [self::kunci()]) === 1;
    }

    /** Juga menjaga sambungan MySQL tetap hidup; false kalau giliran hilang karena sambungannya putus. */
    public static function masihGiliran(): bool
    {
        try {
            return DB::getDriverName() !== 'mysql' || (int) DB::scalar('SELECT IS_USED_LOCK(?) = CONNECTION_ID()', [self::kunci()]) === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public static function lepasGiliran(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::scalar('SELECT RELEASE_LOCK(?)', [self::kunci()]);
        }
    }

    public static function dilihat(): bool
    {
        clearstatcache(true, self::folder('dilihat'));

        return (int) @filemtime(self::folder('dilihat')) > time() - self::DIAM;
    }

    /** Dihitung dari percobaan terakhir, termasuk yang gagal, supaya server yang mati tidak dicoba terus-menerus. */
    public static function waktunya(): bool
    {
        clearstatcache(true, self::folder('dicoba'));

        return (int) @filemtime(self::folder('dicoba')) <= time() - self::SELANG;
    }

    public static function tandaiDicoba(): void
    {
        File::ensureDirectoryExists(self::folder());
        touch(self::folder('dicoba'));
    }

    /** Dipanggil halaman yang terbuka: tandai sedang dilihat, dan jalankan sinkron kalau belum berjalan (di hosting oleh cron.sh). */
    public static function bangunkan(): void
    {
        File::ensureDirectoryExists(self::folder());
        touch(self::folder('dilihat'));
        $php = config('pemantauan.php');
        if (! Server::diatur() || DB::getDriverName() !== 'mysql' || PHP_OS_FAMILY !== 'Windows' || ! is_file($php)
            || (int) DB::scalar('SELECT IS_FREE_LOCK(?)', [self::kunci()]) !== 1) {
            return;
        }
        pclose(popen(sprintf('start "" /B "%s" -d memory_limit=512M "%s" dude:pantau > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }
}
