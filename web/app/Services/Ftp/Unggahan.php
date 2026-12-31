<?php

namespace App\Services\Ftp;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/** Berkas sementara FTP Client: potongan file yang diimport, isi ZIP, dan file yang sedang diunduh. */
class Unggahan
{
    /** Tempat berkas sementara; sisa dari unggahan yang putus dibuang setelah sehari. */
    public static function folder(): string
    {
        $folder = storage_path('app/private/ftp-sementara');
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    public static function bersihkan(): void
    {
        foreach (File::files(self::folder()) as $f) {
            if ($f->getMTime() < time() - 86400) {
                @unlink($f->getPathname());
            }
        }
    }

    public static function berkasBaru(): string
    {
        return self::folder().'/'.Str::random(40);
    }

    /** Tambahkan satu potongan di posisi $mulai. Hasil: jumlah byte yang sudah diterima. */
    public static function tambah(string $berkas, string $potongan, int $mulai): int
    {
        clearstatcache(true, $berkas);
        if ($mulai > 0 && (! is_file($berkas) || filesize($berkas) !== $mulai)) {
            throw new GalatFtp(__('Unggahan terputus di tengah jalan. Import ulang filenya.'));
        }
        $masuk = fopen($potongan, 'rb');
        $keluar = fopen($berkas, $mulai > 0 ? 'ab' : 'wb');
        $tersalin = stream_copy_to_stream($masuk, $keluar);
        fclose($masuk);
        fclose($keluar);
        if ($tersalin !== filesize($potongan)) {
            throw new GalatFtp(__('Ruang disk server aplikasi tidak cukup.'));
        }

        return $mulai + $tersalin;
    }

    /** Nama yang aman di server mana pun: tanpa / \ : * ? " < > |, dan bukan "." atau "..". */
    public static function namaAman(string $nama): string
    {
        $nama = trim((string) preg_replace('~[/\\\\:*?"<>|\x00-\x1F]~u', '_', mb_scrub($nama)));

        return in_array($nama, ['.', '..'], true) ? '' : mb_substr($nama, 0, 200);
    }

    /** "folder/../a.txt" menjadi "folder/a.txt": tidak pernah keluar dari folder tujuan. Kosong = tidak sah. */
    public static function jalurAman(string $jalur): string
    {
        return implode('/', array_filter(array_map(self::namaAman(...), explode('/', str_replace('\\', '/', $jalur))), 'strlen'));
    }

    /** Bongkar ZIP dan unggah isinya satu per satu. Hasil: jumlah file. */
    public static function zip(Klien $ftp, string $berkas, string $tujuan): int
    {
        $zip = new ZipArchive;
        if ($zip->open($berkas, ZipArchive::RDONLY) !== true) {
            throw new GalatFtp(__('File ZIP rusak atau tidak dapat dibuka.'));
        }
        $sementara = self::berkasBaru();
        $jumlah = 0;
        try {
            $ftp->buatFolder($tujuan);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $info = $zip->statIndex($i);
                $jalur = self::jalurAman($info['name']);
                if ($jalur === '') {
                    continue;
                }
                if (preg_match('~[/\\\\]$~', $info['name'])) {
                    $ftp->buatFolder("{$tujuan}/{$jalur}");

                    continue;
                }
                if ($info['size'] > disk_free_space(self::folder()) * .9) {
                    throw new GalatFtp(__('Ruang disk server aplikasi tidak cukup.'));
                }
                $masuk = $zip->getStreamIndex($i);
                if (! $masuk) {
                    throw new GalatFtp(__(':a di dalam ZIP tidak dapat dibaca (rusak atau memakai password).', ['a' => $jalur]));
                }
                $keluar = fopen($sementara, 'wb');
                $tersalin = stream_copy_to_stream($masuk, $keluar);
                fclose($masuk);
                fclose($keluar);
                if ($tersalin !== $info['size']) {
                    throw new GalatFtp(__(':a di dalam ZIP tidak dapat dibaca (rusak atau memakai password).', ['a' => $jalur]));
                }
                $ftp->unggah($sementara, "{$tujuan}/{$jalur}");
                $jumlah++;
            }
        } finally {
            $zip->close();
            @unlink($sementara);
        }

        return $jumlah;
    }
}
