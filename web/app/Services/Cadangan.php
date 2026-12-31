<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/** Cadangan database + berkas unggahan dalam satu zip. web/.env sengaja tidak ikut karena berisi semua password. */
class Cadangan
{
    private const NAMA = '/^noc-\d{8}-\d{6}\.zip$/';

    /** Sebanyak ini selalu disimpan, setua apa pun. */
    private const SISA = 7;

    /** Dipanggil pantau:jaringan tiap 10 detik. Yang gagal dicoba lagi sejam kemudian. */
    public static function bangunkan(): void
    {
        $php = config('pemantauan.php');
        if (! config('cadangan.folder') || PHP_OS_FAMILY !== 'Windows' || ! is_file($php)
            || Cache::get('cadangan_terakhir') === self::hariIni() || ! Cache::add('cadangan_coba', 1, 3600)) {
            return;
        }
        pclose(popen(sprintf('start "" /B "%s" "%s" cadangan:buat > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }

    /**
     * @return array{file: string, ukuran: int, berkas: int, gagal: list<string>} gagal = tempat yang tidak bisa ditulis
     */
    public function buat(): array
    {
        $folder = config('cadangan.folder') ?: throw new RuntimeException('CADANGAN_FOLDER belum diisi di web/.env.');
        $kerja = storage_path('framework/cadangan-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($kerja);
        try {
            $sql = $kerja.'/database.sql';
            $this->dump($sql);
            $zip = $kerja.'/isi.zip';
            $berkas = $this->bungkus($zip, $sql);
            $nama = 'noc-'.now('Asia/Jakarta')->format('Ymd-His').'.zip';
            $sidik = hash_file('sha256', $zip);
            $gagal = [];
            foreach ($folder as $f) {
                try {
                    $this->simpan($zip, rtrim($f, '/\\'), $nama, $sidik);
                } catch (Throwable $e) {
                    $gagal[] = $f.': '.$e->getMessage();
                }
            }
            if (count($gagal) === count($folder)) {
                throw new RuntimeException('Cadangan tidak tersimpan. '.implode(' | ', $gagal));
            }
            Cache::forever('cadangan_terakhir', self::hariIni());

            return ['file' => $nama, 'ukuran' => filesize($zip), 'berkas' => $berkas, 'gagal' => $gagal];
        } finally {
            File::deleteDirectory($kerja);
        }
    }

    protected function dump(string $tujuan): void
    {
        $db = config('database.connections.mysql');
        $p = new Process([
            config('cadangan.mysqldump'), '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'],
            '--single-transaction', '--quick', '--routines', '--default-character-set=utf8mb4', '--result-file='.$tujuan, $db['database'],
        ], env: ['MYSQL_PWD' => (string) $db['password']], timeout: 900);
        $p->run();
        // Baris penutup ini hanya ditulis kalau seluruh isi database selesai disalin.
        $akhir = is_file($tujuan) ? (string) file_get_contents($tujuan, offset: max(0, filesize($tujuan) - 200)) : '';
        if (! $p->isSuccessful() || ! str_contains($akhir, 'Dump completed')) {
            throw new RuntimeException('mysqldump gagal: '.trim($p->getErrorOutput()));
        }
    }

    private function bungkus(string $zip, string $sql): int
    {
        $z = new ZipArchive;
        if ($z->open($zip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Zip tidak bisa dibuat.');
        }
        $z->addFile($sql, 'database.sql');
        $akar = storage_path('app/private');
        $n = 0;
        foreach (is_dir($akar) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($akar, FilesystemIterator::SKIP_DOTS)) : [] as $f) {
            $nama = str_replace('\\', '/', substr($f->getPathname(), strlen($akar) + 1));
            // Salinan The Dude dan unggahan FTP yang belum selesai bisa dibuat ulang sendiri.
            if (! preg_match('#^(dude|ftp-sementara)/|(^|/)\.gitignore$#', $nama)) {
                $z->addFile($f->getPathname(), 'berkas/'.$nama);
                $n++;
            }
        }
        if (! $z->close() || $z->open($zip, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Zip rusak atau disk penuh.');
        }
        $z->close();

        return $n;
    }

    private function simpan(string $zip, string $folder, string $nama, string $sidik): void
    {
        File::ensureDirectoryExists($folder);
        $lama = array_values(array_filter(scandir($folder), fn ($f) => (bool) preg_match(self::NAMA, $f)));
        $sebelum = $lama ? filesize($folder.'/'.end($lama)) : 0;
        if (! copy($zip, "{$folder}/{$nama}.baru") || hash_file('sha256', "{$folder}/{$nama}.baru") !== $sidik || ! rename("{$folder}/{$nama}.baru", "{$folder}/{$nama}")) {
            @unlink("{$folder}/{$nama}.baru");
            throw new RuntimeException('salinan tidak utuh');
        }
        // Isinya mendadak menyusut: mungkin data hilang atau dirusak, jadi cadangan lama jangan dihapus.
        if (filesize($zip) < $sebelum / 2) {
            return;
        }
        $batas = now('Asia/Jakarta')->subDays(config('cadangan.hari'))->format('Ymd-His');
        foreach (array_slice(array_reverse([...$lama, $nama]), self::SISA) as $f) {
            if (substr($f, 4, 15) < $batas) {
                unlink("{$folder}/{$f}");
            }
        }
    }

    private static function hariIni(): string
    {
        return now('Asia/Jakarta')->toDateString();
    }
}
