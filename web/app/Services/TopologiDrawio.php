<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Mengonversi foto JPG/PNG (atau PNG xmlpng bawaan draw.io) menjadi dokumen XML draw.io (<mxfile>),
 * supaya topologi hasil import bisa langsung dibuka dan diedit di editor draw.io.
 */
class TopologiDrawio
{
    private const BATAS_SISI_SIMPAN = 1800;

    private const BATAS_BERKAS_SIMPAN = 1_500_000;

    private const KANVAS_MAKS_LEBAR = 960;

    private const KANVAS_MAKS_TINGGI = 640;

    public static function dariBerkas(string $jalur, int $tipeGambar, int $lebar, int $tinggi): string
    {
        if ($tipeGambar === IMAGETYPE_PNG) {
            $xmlPng = self::ekstrakXmlPng($jalur);
            if ($xmlPng !== null) {
                return $xmlPng;
            }
        }

        [$mime, $isi] = self::siapkanGambar($jalur, $tipeGambar, $lebar, $tinggi);
        $base64 = base64_encode($isi);

        $lebarAsli = max(1, $lebar);
        $tinggiAsli = max(1, $tinggi);
        $skala = min(1, self::KANVAS_MAKS_LEBAR / $lebarAsli, self::KANVAS_MAKS_TINGGI / $tinggiAsli);
        $w = max(1, (int) round($lebarAsli * $skala));
        $h = max(1, (int) round($tinggiAsli * $skala));

        $lebarHalaman = max(1169, $w + 80);
        $tinggiHalaman = max(827, $h + 80);
        $idDiagram = 'import-'.Str::lower(Str::random(12));
        $waktu = gmdate('Y-m-d\TH:i:s\Z');

        // Draw.io memisahkan style dengan ';', jadi data URI di dalam style memakai ',' tanpa ';base64,'.
        $gaya = "shape=image;verticalLabelPosition=bottom;labelBackgroundColor=default;verticalAlign=top;aspect=fixed;imageAspect=0;image=data:{$mime},{$base64};";

        return <<<XML
<mxfile host="app" modified="{$waktu}" agent="Management NOC" version="24.0.0" type="device">
  <diagram id="{$idDiagram}" name="Page-1">
    <mxGraphModel dx="1000" dy="700" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="{$lebarHalaman}" pageHeight="{$tinggiHalaman}" math="0" shadow="0">
      <root>
        <mxCell id="0" />
        <mxCell id="1" parent="0" />
        <mxCell id="2" value="" style="{$gaya}" vertex="1" parent="1">
          <mxGeometry x="40" y="40" width="{$w}" height="{$h}" as="geometry" />
        </mxCell>
      </root>
    </mxGraphModel>
  </diagram>
</mxfile>
XML;
    }

    /** Jika PNG berasal dari export draw.io (xmlpng), ambil XML aslinya agar seluruh shape tetap utuh. */
    private static function ekstrakXmlPng(string $jalur): ?string
    {
        $fh = @fopen($jalur, 'rb');
        if (! $fh) {
            return null;
        }

        try {
            if (fread($fh, 8) !== "\x89PNG\r\n\x1a\n") {
                return null;
            }
            while (! feof($fh)) {
                $kepala = fread($fh, 8);
                if (strlen($kepala) < 8) {
                    break;
                }
                $info = unpack('Npanjang/a4jenis', $kepala);
                $panjang = $info['panjang'];
                $jenis = $info['jenis'];

                if ($panjang > 20 * 1024 * 1024) {
                    break;
                }

                $isi = $panjang > 0 ? fread($fh, $panjang) : '';
                if (strlen($isi) < $panjang) {
                    break;
                }
                fread($fh, 4); // CRC

                if ($jenis === 'tEXt' && str_starts_with($isi, "mxfile\0")) {
                    $xml = urldecode(substr($isi, 7));
                    if (Str::contains($xml, ['<mxfile', '<mxGraphModel'])) {
                        return $xml;
                    }
                } elseif ($jenis === 'zTXt' && str_starts_with($isi, "mxfile\0\0")) {
                    $teks = @gzuncompress(substr($isi, 8));
                    if (is_string($teks)) {
                        $xml = urldecode($teks);
                        if (Str::contains($xml, ['<mxfile', '<mxGraphModel'])) {
                            return $xml;
                        }
                    }
                } elseif ($jenis === 'IEND') {
                    break;
                }
            }
        } finally {
            fclose($fh);
        }

        return null;
    }

    /**
     * Kecilkan foto yang terlalu besar untuk disematkan ke XML draw.io agar tetap cepat dimuat
     * dan aman dari batas paket database.
     *
     * @return array{0: string, 1: string}
     */
    private static function siapkanGambar(string $jalur, int $tipeGambar, int $lebar, int $tinggi): array
    {
        $mime = $tipeGambar === IMAGETYPE_JPEG ? 'image/jpeg' : 'image/png';
        $ukuran = @filesize($jalur) ?: 0;
        $perluPerkecil = $lebar > self::BATAS_SISI_SIMPAN
            || $tinggi > self::BATAS_SISI_SIMPAN
            || $ukuran > self::BATAS_BERKAS_SIMPAN;

        if ($perluPerkecil && function_exists('imagecreatetruecolor')) {
            $sumber = $tipeGambar === IMAGETYPE_JPEG
                ? @imagecreatefromjpeg($jalur)
                : @imagecreatefrompng($jalur);

            if ($sumber !== false) {
                $skala = min(1, self::BATAS_SISI_SIMPAN / max(1, $lebar), self::BATAS_SISI_SIMPAN / max(1, $tinggi));
                $baruW = max(1, (int) round($lebar * $skala));
                $baruH = max(1, (int) round($tinggi * $skala));
                $tujuan = imagecreatetruecolor($baruW, $baruH);

                if ($tipeGambar === IMAGETYPE_PNG) {
                    imagealphablending($tujuan, false);
                    imagesavealpha($tujuan, true);
                    imagefill($tujuan, 0, 0, imagecolorallocatealpha($tujuan, 0, 0, 0, 127));
                }

                imagecopyresampled($tujuan, $sumber, 0, 0, 0, 0, $baruW, $baruH, $lebar, $tinggi);

                ob_start();
                if ($tipeGambar === IMAGETYPE_JPEG) {
                    imagejpeg($tujuan, null, 88);
                } else {
                    imagepng($tujuan, null, 6);
                }
                $hasil = ob_get_clean();

                imagedestroy($sumber);
                imagedestroy($tujuan);

                if (is_string($hasil) && $hasil !== '') {
                    return [$mime, $hasil];
                }
            }
        }

        return [$mime, (string) file_get_contents($jalur)];
    }
}
