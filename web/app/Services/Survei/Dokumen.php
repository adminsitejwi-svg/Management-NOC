<?php

namespace App\Services\Survei;

use App\Models\LaporanTeknis;
use Dompdf\Dompdf;
use Dompdf\Options;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen Technical Support Report (Survey, Installation, Troubleshoot Report, dan Preventive Maintenance), sama dengan portal dev.jwi.id (dari docx "... Report Form Yesnet").
 * Halaman View dan PDF memakai view yang sama (survei/dokumen, instalasi/dokumen, troubleshoot/dokumen, preventif/dokumen). Isinya selalu bahasa Indonesia.
 */
class Dokumen
{
    /** warna = warna kop dan tabel, diambil dari logonya. */
    public const PERUSAHAAN = [
        'PT JURAGAN WIFI INDONESIA' => ['logo' => 'juragan-wifi-indonesia', 'warna' => '#0000FF'],
        'PT NORLEC TELEKOMUNIKASI INDONESIA' => ['logo' => 'norlec-telekomunikasi-indonesia', 'warna' => '#04619C'],
        'PT GENEZIS MITRA TECHNOLOGY' => ['logo' => 'genezis-mitra-technology', 'warna' => '#344C2E'],
        'PT RTIGA GLOBAL MEDIA' => ['logo' => 'rtiga-global-media', 'warna' => '#1A75BB'],
    ];

    /** Huruf bawaan dompdf, untuk judul di server yang tidak punya Open Sans; Helvetica membuat judulnya keluar dari bar. */
    private const DEJAVU = __DIR__.'/../../../vendor/dompdf/dompdf/lib/fonts/';

    /** Keluarga huruf seperti di docx => [biasa, tebal]; yang pertama ada di komputer ini dipakai, selain itu huruf bawaan dompdf. */
    private const HURUF = [
        'srcaladea' => [
            ['C:/Windows/Fonts/cambria.ttc', 'C:/Windows/Fonts/cambriab.ttf'],
            ['/usr/share/fonts/truetype/crosextra/Caladea-Regular.ttf', '/usr/share/fonts/truetype/crosextra/Caladea-Bold.ttf'],
        ],
        'sropensans' => [
            ['C:/Windows/Fonts/OpenSans-Regular.ttf', 'C:/Windows/Fonts/OpenSans-Bold.ttf'],
            ['C:/Windows/Fonts/segoeui.ttf', 'C:/Windows/Fonts/segoeuib.ttf'],
            ['/usr/share/fonts/truetype/open-sans/OpenSans-Regular.ttf', '/usr/share/fonts/truetype/open-sans/OpenSans-Bold.ttf'],
            [self::DEJAVU.'DejaVuSans.ttf', self::DEJAVU.'DejaVuSans-Bold.ttf'],
        ],
        'srcorbel' => [
            ['C:/Windows/Fonts/corbel.ttf', 'C:/Windows/Fonts/corbelb.ttf'],
            ['/usr/share/fonts/truetype/open-sans/OpenSans-Regular.ttf', '/usr/share/fonts/truetype/open-sans/OpenSans-Bold.ttf'],
            [self::DEJAVU.'DejaVuSans.ttf', self::DEJAVU.'DejaVuSans-Bold.ttf'],
        ],
    ];

    public static function logo(string $perusahaan): string
    {
        return 'logo/perusahaan/'.self::PERUSAHAAN[$perusahaan]['logo'].'.png';
    }

    /** SVR-24-12-2026-001.pdf */
    public static function namaFile(LaporanTeknis $s): string
    {
        return preg_replace('/[^A-Za-z0-9\-]+/', '-', $s->nomor()).'.pdf';
    }

    public static function html(LaporanTeknis $s, bool $pdf = false): string
    {
        $foto = [];
        foreach ($s->lampiran ?? [] as $l) {
            if ($g = self::foto($s::RUTE, $l['file'])) {
                $foto[] = $g + ['ket' => (string) $l['ket']];
            }
        }

        return view($s::RUTE.'.dokumen', [
            'sr' => $s,
            'pdf' => $pdf,
            // Tanpa Cambria/Caladea, PDF memakai Times yang lebih pendek; jarak barisnya direnggangkan supaya sama.
            'regang' => array_filter(self::HURUF['srcaladea'], fn (array $h) => is_file($h[0]) && is_file($h[1])) ? 1 : 1.29,
            'utama' => self::PERUSAHAAN[$s->perusahaan]['warna'],
            'logo' => self::gambarLogo(self::logo($s->perusahaan)),
            'fotoSrc' => $foto,
        ])->render();
    }

    /** PDF terkunci: bisa dibuka dan dicetak, tidak bisa diubah atau disalin. */
    public static function pdf(LaporanTeknis $s): string
    {
        $folder = self::folder('dompdf');
        $dompdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'fontDir' => $folder, 'fontCache' => $folder, 'defaultFont' => 'Times-Roman', 'fontHeightRatio' => 1.0]));
        self::daftarkanHuruf($dompdf);
        $dompdf->loadHtml('<!doctype html><html lang="id"><head><meta charset="utf-8"><title>'.e($s->nomor()).'</title>'
            .'<style>@page { size: A4; margin: '.$s::MARGIN.'; } body { margin: 0; }</style></head><body>'.self::html($s, true).'</body></html>');
        $dompdf->setPaper('A4');
        $dompdf->render();
        $dompdf->getCanvas()->get_cpdf()->setEncryption('', bin2hex(random_bytes(16)), ['print']);

        return $dompdf->output();
    }

    private static function folder(string $nama): string
    {
        $folder = storage_path("framework/cache/{$nama}");
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        return $folder;
    }

    private static function daftarkanHuruf(Dompdf $dompdf): void
    {
        $huruf = $dompdf->getFontMetrics();
        foreach (self::HURUF as $keluarga => $calon) {
            foreach ($calon as [$biasa, $tebal]) {
                if (! is_file($biasa) || ! is_file($tebal)) {
                    continue;
                }
                $biasa = str_ends_with($biasa, '.ttc') ? self::ttf($biasa) : $biasa;
                // dompdf hanya membaca berkas di dalam chroot.
                $dompdf->getOptions()->setChroot([...$dompdf->getOptions()->getChroot(), dirname($biasa), dirname($tebal)]);
                $huruf->registerFont(['family' => $keluarga, 'weight' => 'normal', 'style' => 'normal'], $biasa);
                $huruf->registerFont(['family' => $keluarga, 'weight' => 'bold', 'style' => 'normal'], $tebal);
                break;
            }
        }
    }

    /** Huruf pertama dari kumpulan .ttc sebagai .ttf, karena dompdf tidak bisa membaca .ttc. */
    private static function ttf(string $ttc): string
    {
        $tujuan = self::folder('dompdf').'/'.pathinfo($ttc, PATHINFO_FILENAME).'-'.filemtime($ttc).'.ttf';
        if (is_file($tujuan)) {
            return $tujuan;
        }
        $d = file_get_contents($ttc);
        $awal = unpack('N', $d, 12)[1];
        $jumlah = unpack('n', $d, $awal + 4)[1];
        [$daftar, $isi] = ['', ''];
        for ($i = 0; $i < $jumlah; $i++) {
            $r = unpack('a4nama/Ncek/Nposisi/Npanjang', $d, $awal + 12 + 16 * $i);
            $daftar .= $r['nama'].pack('NNN', $r['cek'], 12 + 16 * $jumlah + strlen($isi), $r['panjang']);
            $isi .= substr($d, $r['posisi'], $r['panjang']).str_repeat("\0", (4 - $r['panjang'] % 4) % 4);
        }
        file_put_contents($tujuan, substr($d, $awal, 12).$daftar.$isi, LOCK_EX);

        return $tujuan;
    }

    /**
     * Logo tanpa ruang kosong di sekelilingnya, supaya besar di kotak logo kop.
     *
     * @return array{src: string, w: int, h: int}
     */
    private static function gambarLogo(string $logo): array
    {
        $asal = public_path($logo);

        return self::simpanan('logo|'.$logo.'|'.filemtime($asal), 'png', function () use ($asal) {
            $g = @imagecreatefromstring(file_get_contents($asal));
            [$kiri, $atas, $kanan, $bawah] = [imagesx($g), imagesy($g), -1, -1];
            for ($y = 0; $y < imagesy($g); $y += 2) {
                for ($x = 0; $x < imagesx($g); $x += 2) {
                    $w = imagecolorsforindex($g, imagecolorat($g, $x, $y));
                    if ($w['alpha'] < 100 && min($w['red'], $w['green'], $w['blue']) < 235) {
                        [$kiri, $atas, $kanan, $bawah] = [min($kiri, $x), min($atas, $y), max($kanan, $x), max($bawah, $y)];
                    }
                }
            }
            [$kiri, $atas] = [max(0, $kiri - 4), max(0, $atas - 4)];
            $g = imagecrop($g, ['x' => $kiri, 'y' => $atas, 'width' => min(imagesx($g) - $kiri, $kanan - $kiri + 5), 'height' => min(imagesy($g) - $atas, $bawah - $atas + 5)]);
            imagesavealpha($g, true);

            return $g;
        });
    }

    /**
     * Foto diperkecil (sisi terpanjang 1200 px) supaya PDF-nya ringan. null = berkasnya hilang atau rusak.
     *
     * @return array{src: string, w: int, h: int}|null
     */
    private static function foto(string $folder, string $nama): ?array
    {
        $disk = Storage::disk('local');
        $berkas = $folder.'/'.basename($nama);
        if (! $disk->exists($berkas)) {
            return null;
        }

        return self::simpanan('foto|'.$disk->path($berkas).'|'.$disk->lastModified($berkas), 'jpg', function () use ($disk, $berkas) {
            $asal = @imagecreatefromstring($disk->get($berkas));
            if (! $asal) {
                return null;
            }
            $skala = min(1, 1200 / max(imagesx($asal), imagesy($asal)));
            [$w, $h] = [max(1, (int) round(imagesx($asal) * $skala)), max(1, (int) round(imagesy($asal) * $skala))];
            $g = imagecreatetruecolor($w, $h);
            imagefill($g, 0, 0, 0xFFFFFF);
            imagecopyresampled($g, $asal, 0, 0, 0, 0, $w, $h, imagesx($asal), imagesy($asal));
            // Foto dari HP menyimpan arah kameranya di EXIF.
            $arah = function_exists('exif_read_data') && str_ends_with($disk->mimeType($berkas), 'jpeg') ? (@exif_read_data($disk->path($berkas))['Orientation'] ?? 1) : 1;
            $putar = [3 => 180, 6 => -90, 8 => 90][$arah] ?? 0;

            return $putar ? imagerotate($g, $putar, 0) : $g;
        });
    }

    /** @param callable(): ?GdImage $buat */
    private static function simpanan(string $kunci, string $jenis, callable $buat): ?array
    {
        $berkas = self::folder('survei').'/'.md5($kunci).".{$jenis}";
        if (! is_file($berkas)) {
            $g = $buat();
            if (! $g) {
                return null;
            }
            $jenis === 'png' ? imagepng($g, $berkas) : imagejpeg($g, $berkas, 80);
        }
        [$w, $h] = getimagesize($berkas);

        return ['src' => 'data:image/'.($jenis === 'png' ? 'png' : 'jpeg').';base64,'.base64_encode(file_get_contents($berkas)), 'w' => $w, 'h' => $h];
    }
}
