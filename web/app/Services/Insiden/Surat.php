<?php

namespace App\Services\Insiden;

use App\Models\LaporanInsiden;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;

/**
 * Surat Incident Report. Susunan dan ukurannya mengikuti "Incident Report PT. Dharma Satya Nusantara.docx".
 * Halaman View dan PDF memakai view yang sama (insiden/surat), jadi isinya selalu sama.
 */
class Surat
{
    /** Alamat dan jabatan sama untuk semua perusahaan; isi suratnya selalu bahasa Indonesia. */
    public const JABATAN = 'Head Of NOC';

    public const ALAMAT = ['MTH Square Lantai 2 No.219', 'Jl. MT Haryono Kav 10 Bidara Cina Jatinegara'];

    /** Isi pilihan Perusahaan. merek = tulisan dalam kurung di surat. */
    public const PERUSAHAAN = [
        'PT Juragan Wifi Indonesia' => ['merek' => 'SPEEDNET', 'logo' => 'juragan-wifi-indonesia'],
        'PT Norlec Telekomunikasi Indonesia' => ['merek' => 'SPRINTNET', 'logo' => 'norlec-telekomunikasi-indonesia'],
        'PT Genezis Mitra Technology' => ['merek' => 'FLAZZNET', 'logo' => 'genezis-mitra-technology'],
        'PT RTIGA Global Media' => ['merek' => 'RNET', 'logo' => 'rtiga-global-media'],
    ];

    public static function logo(string $perusahaan): string
    {
        return 'logo/perusahaan/'.self::PERUSAHAAN[$perusahaan]['logo'].'.png';
    }

    /** Tanpa karakter yang dilarang di nama file. */
    public static function namaFile(LaporanInsiden $l): string
    {
        return trim(preg_replace('/[^\pL\pN .,&()\-]+/u', ' ', "Incident Report {$l->pelanggan}")).'.pdf';
    }

    public static function html(LaporanInsiden $l, bool $pdf = false): string
    {
        return view('insiden.surat', [
            'l' => $l,
            'pdf' => $pdf,
            'nama' => $l->perusahaan.' ('.self::PERUSAHAAN[$l->perusahaan]['merek'].')',
            'potongan' => self::potongan($l),
            'logo' => self::gambar(file_get_contents(public_path(self::logo($l->perusahaan)))),
            'ttd' => self::tandaTangan($l),
        ])->render();
    }

    /** PDF terkunci: bisa dibuka dan dicetak, tidak bisa diubah atau disalin. */
    public static function pdf(LaporanInsiden $l): string
    {
        $folder = storage_path('framework/cache/dompdf');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $atur = new Options(['isRemoteEnabled' => false, 'fontDir' => $folder, 'fontCache' => $folder, 'defaultFont' => 'Times-Roman']);
        $huruf = 'C:/Windows/Fonts';
        $atur->setChroot([...$atur->getChroot(), $huruf]);
        $dompdf = new Dompdf($atur);

        // Times New Roman bawaan Windows supaya karakter di luar huruf Latin ikut tercetak; tanpa itu dipakai Times bawaan PDF.
        if (is_file("{$huruf}/times.ttf") && is_file("{$huruf}/timesbd.ttf")) {
            foreach (['normal' => 'times', 'bold' => 'timesbd'] as $tebal => $berkas) {
                $dompdf->getFontMetrics()->registerFont(['family' => 'surat', 'weight' => $tebal, 'style' => 'normal'], "{$huruf}/{$berkas}.ttf");
            }
        }

        $dompdf->loadHtml(self::html($l, true));
        $dompdf->setPaper('A4');
        $dompdf->render();
        $dompdf->getCanvas()->get_cpdf()->setEncryption('', bin2hex(random_bytes(16)), ['print']);

        return $dompdf->output();
    }

    /**
     * Baris tabel surat. dompdf tidak bisa memotong satu baris tabel di antara dua halaman (sisanya hilang),
     * jadi informasi yang panjang dipecah jadi beberapa baris tabel tanpa garis di antaranya.
     *
     * @return list<array{waktu: string, informasi: string, awal: bool, akhir: bool}>
     */
    private static function potongan(LaporanInsiden $l): array
    {
        $hasil = [];
        foreach ($l->baris as $b) {
            $bagian = [[]];
            $tinggi = 0;
            foreach (explode("\n", $b->informasi) as $teks) {
                foreach (mb_str_split($teks, 1000) ?: [''] as $potong) {
                    $perlu = (int) ceil(max(1, mb_strlen($potong)) / 60);
                    if ($tinggi && $tinggi + $perlu > 15) {
                        $bagian[] = [];
                        $tinggi = 0;
                    }
                    $bagian[array_key_last($bagian)][] = $potong;
                    $tinggi += $perlu;
                }
            }
            foreach ($bagian as $n => $isi) {
                $hasil[] = [
                    'waktu' => $n ? '' : $b->wib()->locale('id')->translatedFormat('H:i \\W\\I\\B d F Y'),
                    'informasi' => implode("\n", $isi), 'awal' => $n === 0, 'akhir' => $n === array_key_last($bagian),
                ];
            }
        }

        return $hasil;
    }

    /**
     * Tanda tangan tanpa tepi kosong dan tanpa latar putih, supaya stempel di belakangnya tetap terlihat.
     *
     * @return array{src: string, lebar: int, tinggi: int}|null
     */
    public static function tandaTangan(LaporanInsiden $l): ?array
    {
        $disk = Storage::disk('local');
        $asal = $l->tanda_tangan && $disk->exists($l->tanda_tangan) ? @imagecreatefromstring($disk->get($l->tanda_tangan)) : false;
        if (! $asal) {
            return null;
        }
        $skala = min(1, 900 / max(imagesx($asal), imagesy($asal)));
        [$lebar, $tinggi] = [max(1, (int) (imagesx($asal) * $skala)), max(1, (int) (imagesy($asal) * $skala))];
        $g = imagecreatetruecolor($lebar, $tinggi);
        imagefill($g, 0, 0, 0xFFFFFF);
        imagecopyresampled($g, $asal, 0, 0, 0, 0, $lebar, $tinggi, imagesx($asal), imagesy($asal));

        // Makin putih makin tembus pandang; di atas kertas putih hasilnya sama dengan gambar aslinya.
        imagealphablending($g, false);
        imagesavealpha($g, true);
        [$kiri, $atas, $kanan, $bawah] = [$lebar, $tinggi, -1, -1];
        for ($y = 0; $y < $tinggi; $y++) {
            for ($x = 0; $x < $lebar; $x++) {
                $w = imagecolorat($g, $x, $y);
                [$r, $h, $b] = [$w >> 16 & 255, $w >> 8 & 255, $w & 255];
                $pekat = 255 - min($r, $h, $b);
                if ($pekat < 16) {
                    imagesetpixel($g, $x, $y, 0x7FFFFFFF);

                    continue;
                }
                $warna = fn (int $c) => (int) (255 - (255 - $c) * 255 / $pekat);
                imagesetpixel($g, $x, $y, (127 - intdiv($pekat, 2)) << 24 | $warna($r) << 16 | $warna($h) << 8 | $warna($b));
                [$kiri, $atas, $kanan, $bawah] = [min($kiri, $x), min($atas, $y), max($kanan, $x), max($bawah, $y)];
            }
        }
        if ($kanan < 0) {
            return null; // gambarnya kosong
        }
        $g = imagecrop($g, ['x' => $kiri, 'y' => $atas, 'width' => $kanan - $kiri + 1, 'height' => $bawah - $atas + 1]);
        imagesavealpha($g, true);
        ob_start();
        imagepng($g);

        return self::gambar(ob_get_clean());
    }

    /** @return array{src: string, lebar: int, tinggi: int} */
    private static function gambar(string $isi): array
    {
        [$lebar, $tinggi, $jenis] = getimagesizefromstring($isi);

        return ['src' => 'data:'.image_type_to_mime_type($jenis).';base64,'.base64_encode($isi), 'lebar' => $lebar, 'tinggi' => $tinggi];
    }
}
