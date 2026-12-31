<?php

namespace App\Services\Laporan;

use App\Models\DailyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Daily Report sebagai Excel, sama dengan "Daily Report Fahri 09 Maret 2026.xlsx": sheet Daily Activity dan Lampiran.
 * Gaya sel (nomor s="..."), huruf, dan temanya dari resources/excel/daily-report.xlsx, yaitu berkas acuan itu tanpa isinya.
 */
class ExcelHarian
{
    /** Ukuran dalam EMU: 1 pt = 12.700, 1 piksel = 9.525. */
    private const PT = 12700;

    private const BARIS = 184150; // 14,5 pt

    private const KOLOM = 609600; // lebar kolom bawaan, 64 piksel

    private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    /** Judul kolom durasi, dua ukuran huruf dalam satu sel. */
    private const DURASI = '<si><r><t xml:space="preserve">Duration in minutes '."\n".'</t></r><r><rPr><sz val="8"/><color theme="1"/><rFont val="Century Gothic"/><family val="2"/></rPr><t>(auto-calculates)</t></r></si>';

    /** @var array<string, int> isi sel teks => nomornya di sharedStrings */
    private array $teks = [];

    /** @var array<string, string> bagian berkas => isinya */
    private array $bagian = [];

    private int $gambar = 0;

    private function __construct(private DailyReport $d) {}

    public static function buat(DailyReport $d): string
    {
        return (new self($d))->susun();
    }

    private function susun(): string
    {
        $this->bagian['xl/worksheets/sheet1.xml'] = $this->kegiatan();
        $this->bagian['xl/worksheets/sheet2.xml'] = $this->lampiran();
        $this->bagian['xl/sharedStrings.xml'] = self::XML.'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.implode('', array_keys($this->teks)).'</sst>';
        $kini = gmdate('Y-m-d\TH:i:s\Z');
        $this->bagian['docProps/core.xml'] = self::XML.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>'.self::aman($this->d->nama).'</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.$kini.'</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">'.$kini.'</dcterms:modified></cp:coreProperties>';

        $berkas = tempnam(sys_get_temp_dir(), 'dr');
        try {
            $zip = new ZipArchive;
            if (! copy(resource_path('excel/daily-report.xlsx'), $berkas) || $zip->open($berkas) !== true) {
                throw new RuntimeException('Cetakan Excel Daily Report tidak bisa dibuka.');
            }
            // Sheet tanpa gambar tidak punya berkas drawing, jadi tidak boleh tercatat di sini.
            $this->bagian['[Content_Types].xml'] = preg_replace_callback('#<Override PartName="/(xl/drawings/[^"]+)"[^>]*/>#', fn (array $m) => isset($this->bagian[$m[1]]) ? $m[0] : '', $zip->getFromName('[Content_Types].xml'));
            foreach ($this->bagian as $nama => $isi) {
                $zip->addFromString($nama, $isi);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Excel Daily Report gagal disimpan.');
            }

            return file_get_contents($berkas);
        } finally {
            @unlink($berkas);
        }
    }

    /** Sheet Daily Activity: kolom B sampai F. */
    private function kegiatan(): string
    {
        $d = $this->d;
        $l = DailyReport::LABEL;
        $judul = fn (array $isi, int $gaya = 2) => $this->sel($isi, $gaya);
        $baris = [
            $this->baris(1, $this->sel(['Daily Activity Report Template '], 1), 27),
            $this->baris(2, $judul([$l['nama'], $l['departemen'], $l['jabatan'], $l['manager'], $l['tanggal']])),
            $this->baris(3, $this->sel([$d->nama, $d->departemen, $d->jabatan, $d->manager], 3).$this->sel([$d->tanggalTeks()], 4, 'F')),
            $this->baris(4, '<c r="B#" s="1"/>', 27),
            $this->baris(5, $judul([$l['shift_mulai'], $l['shift_selesai'], 'Total Hours (auto-calculates)', $l['lokasi'], $l['kontak']])),
            $this->baris(6, $this->angka('B', 5, self::hari($d->shift_mulai)).$this->angka('C', 5, self::hari($d->shift_selesai))
                .$this->angka('D', 6, DailyReport::jam($d->shift_mulai, $d->shift_selesai), 'MOD(C6 - B6, 1) * 24').$this->sel([$d->lokasi, $d->kontak], 3, 'E')),
            $this->baris(8, $judul([$l['kegiatan'], $l['mulai'], $l['selesai']], 7).'<c r="E#" s="8" t="s"><v>'.$this->nomor(self::DURASI).'</v></c>'.$this->sel([$l['catatan']], 7, 'F'), 27.5),
        ];
        $n = 9;
        foreach ($d->kegiatan as $k) {
            $mulai = self::hari($k['mulai']);
            $selesai = self::hari($k['selesai']);
            $baris[] = $this->baris($n, $this->sel([$k['kegiatan']], 9).$this->angka('C', 5, $mulai).$this->angka('D', 5, $selesai < $mulai ? $selesai + 1 : $selesai) // lewat tengah malam = hari berikutnya
                .$this->angka('E', 10, DailyReport::jam($k['mulai'], $k['selesai']), "(D{$n} - C{$n}) * 24").$this->sel([$k['catatan']], 9, 'F'));
            $n++;
        }

        $kosong = fn (string $kolom, int $gaya) => implode('', array_map(fn (string $k) => "<c r=\"{$k}#\" s=\"{$gaya}\"/>", str_split($kolom)));
        $ttd = $n + 4;
        $tanggal = (int) CarbonImmutable::parse('1899-12-30', 'UTC')->diffInDays(CarbonImmutable::parse($d->tanggal, 'UTC'));
        array_push($baris,
            $this->baris($n, $this->sel([$l['ringkasan']], 11), 30),
            // Sel gabungan tidak ditinggikan otomatis oleh Excel.
            $this->baris($n + 1, $this->sel([$d->ringkasan], 22).$kosong('CDEF', 23), ($jumlah = self::jumlahBaris((string) $d->ringkasan, 170)) > 1 ? min(409, $jumlah * 11.5 + 3) : null, true),
            $this->baris($n + 2, $kosong('B', 1), 27),
            $this->baris($n + 3, $judul([$l['nama'], $l['tanda_tangan'], $l['tanggal']]).$kosong('EF', 12)),
            $this->baris($ttd, $this->sel([$d->nama], 24).$kosong('C', 24).$this->angka('D', 26, $tanggal).$kosong('EF', 12), 14.5, true),
            $this->baris($ttd + 1, $kosong('BC', 25).$kosong('D', 27), 72, true),
        );

        $gambar = '';
        if ($ukuran = $this->ukuran($d->tanda_tangan)) {
            // Di tengah kolom tanda tangan, paling besar 1.905.000 x 1.078.302 seperti berkas acuannya.
            $skala = min(1905000 / $ukuran[0], 1078302 / $ukuran[1]);
            [$lebar, $tinggi] = [(int) ($ukuran[0] * $skala), (int) ($ukuran[1] * $skala)];
            $kiri = 1397001 - intdiv($lebar, 2);
            $atas = 27215 + intdiv(1078302 - $tinggi, 2);
            $letak = function (int $y) use ($ttd) {
                foreach ([self::BARIS, 72 * self::PT] as $i => $t) {
                    if ($y < $t) {
                        return [$ttd - 1 + $i, $y];
                    }
                    $y -= $t;
                }

                return [$ttd + 1, $y];
            };
            $gambar = $this->drawing(1, [$this->pasang(1, $d->tanda_tangan, [2, $kiri], $letak($atas), [2, $kiri + $lebar], $letak($atas + $tinggi), $lebar, $tinggi)]);
        }

        return $this->sheet('B1:F'.($ttd + 1), '<cols><col min="1" max="1" width="4.08984375" customWidth="1"/><col min="2" max="6" width="39" customWidth="1"/></cols>', $baris,
            ['B'.($n + 1).':F'.($n + 1), "B{$ttd}:B".($ttd + 1), "C{$ttd}:C".($ttd + 1), "D{$ttd}:D".($ttd + 1)], $gambar, true);
    }

    /** Sheet Lampiran: keterangan di A:G, gambarnya di H:S. */
    private function lampiran(): string
    {
        $kolom = range('A', 'S');
        $deret = fn (array $gaya) => implode('', array_map(fn (string $k, int $s) => "<c r=\"{$k}#\" s=\"{$s}\"/>", $kolom, $gaya));
        $judul = $deret(array_fill(0, 19, 28));
        $baris = [$this->baris(1, str_replace('<c r="A#" s="28"/>', $this->sel([$this->d->judulLampiran()], 28, 'A'), $judul)), $this->baris(2, $judul)];
        $gabung = ['A1:S2'];
        $pasangan = [];
        $n = 3;

        foreach ($this->d->lampiran as $l) {
            $ukuran = $this->ukuran($l['gambar']);
            [$lebar, $tinggi] = $ukuran ? [7100000, (int) (7100000 * $ukuran[1] / $ukuran[0])] : [0, 0];
            if ($tinggi > 30 * self::BARIS) { // gambar tegak: dikecilkan supaya tidak memanjang ke bawah
                [$lebar, $tinggi] = [(int) ($lebar * 30 * self::BARIS / $tinggi), 30 * self::BARIS];
            }
            $jumlah = max(5, self::jumlahBaris($l['keterangan'], 48) + 2, (int) round((100000 + $tinggi) / self::BARIS + 1.15));
            $akhir = $n + $jumlah - 1;
            for ($i = $n; $i <= $akhir; $i++) {
                // Garis tepi: baris pertama, baris terakhir, dan yang di antaranya.
                [$a, $h] = $i === $n ? [38, 13] : ($i === $akhir ? [44, 19] : [41, 16]);
                $isi = $deret([$a, ...array_fill(0, 5, $a + 1), $a + 2, ...array_fill(0, 11, $h), $h + 1]);
                $baris[] = $this->baris($i, $i === $n ? str_replace('<c r="A#" s="38"/>', $this->sel([$l['keterangan']], 38, 'A'), $isi) : $isi);
            }
            $gabung[] = "A{$n}:G{$akhir}";
            if ($ukuran) {
                $kiri = 107600 + intdiv(7100000 - $lebar, 2);
                $kanan = $kiri + $lebar;
                $pasangan[] = $this->pasang(count($pasangan) + 1, $l['gambar'], [7 + intdiv($kiri, self::KOLOM), $kiri % self::KOLOM], [$n - 1, 100000],
                    [7 + intdiv($kanan, self::KOLOM), $kanan % self::KOLOM], [$n - 1 + intdiv(100000 + $tinggi, self::BARIS), (100000 + $tinggi) % self::BARIS], $lebar, $tinggi);
            }
            $n = $akhir + 1;
        }

        return $this->sheet('A1:S'.($n - 1), '', $baris, $gabung, $pasangan ? $this->drawing(2, $pasangan) : '');
    }

    /** @param list<string> $baris */
    private function sheet(string $luas, string $kolom, array $baris, array $gabung, string $gambar, bool $terbuka = false): string
    {
        return self::XML.'<worksheet '.self::NS.'><dimension ref="'.$luas.'"/><sheetViews><sheetView '.($terbuka ? 'tabSelected="1" ' : '').'zoomScale="70" zoomScaleNormal="70" workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="14.5"/>'
            .$kolom.'<sheetData>'.implode('', $baris).'</sheetData><mergeCells count="'.count($gabung).'">'.implode('', array_map(fn (string $g) => "<mergeCell ref=\"{$g}\"/>", $gabung)).'</mergeCells>'
            .'<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'.$gambar.'</worksheet>';
    }

    /** Tingginya disesuaikan Excel dengan isi, kecuali $tetap. "#" di isinya diganti nomor baris. */
    private function baris(int $n, string $isi, ?float $tinggi = null, bool $tetap = false): string
    {
        return "<row r=\"{$n}\"".($tinggi ? " ht=\"{$tinggi}\"".($tetap ? ' customHeight="1"' : '') : '').'>'.str_replace('#"', "{$n}\"", $isi).'</row>';
    }

    /** Sel teks berurutan ke kanan mulai kolom itu; teksnya lewat sharedStrings, jadi tidak pernah dibaca sebagai rumus. */
    private function sel(array $isi, int $gaya, string $mulai = 'B'): string
    {
        $hasil = '';
        foreach ($isi as $i => $teks) {
            $k = chr(ord($mulai) + $i);
            $hasil .= (string) $teks === '' ? "<c r=\"{$k}#\" s=\"{$gaya}\"/>" : "<c r=\"{$k}#\" s=\"{$gaya}\" t=\"s\"><v>".$this->nomor('<si><t xml:space="preserve">'.self::aman($teks).'</t></si>').'</v></c>';
        }

        return $hasil;
    }

    private function angka(string $kolom, int $gaya, float|int $nilai, string $rumus = ''): string
    {
        return "<c r=\"{$kolom}#\" s=\"{$gaya}\">".($rumus ? "<f>{$rumus}</f>" : '').'<v>'.json_encode($nilai).'</v></c>';
    }

    private function nomor(string $si): int
    {
        return $this->teks[$si] ??= count($this->teks);
    }

    /** "08:00" => bagian dari satu hari, seperti jam di Excel. */
    private static function hari(string $jam): float
    {
        return ((int) substr($jam, 0, 2) * 60 + (int) substr($jam, 3, 2)) / 1440;
    }

    private static function jumlahBaris(string $teks, int $perBaris): int
    {
        return array_sum(array_map(fn (string $b) => max(1, (int) ceil(mb_strlen($b) / $perBaris)), preg_split('/\R/u', $teks)));
    }

    private static function aman(string $teks): string
    {
        // Karakter kendali tidak boleh ada di XML; Excel menolak berkasnya.
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', str_replace(["\r\n", "\r"], "\n", $teks)), ENT_XML1 | ENT_QUOTES);
    }

    /** @return array{int, int}|null lebar dan tinggi gambar; null = tidak ada berkasnya */
    private function ukuran(?string $berkas): ?array
    {
        $isi = $berkas ? Storage::disk('local')->get($berkas) : null;
        $u = $isi ? @getimagesizefromstring($isi) : false;

        return $u && $u[0] && $u[1] ? [$u[0], $u[1]] : null;
    }

    /** @return array{string, string} [anchor gambar, relasinya]; [kolom atau baris (dari 0), geseran] */
    private function pasang(int $id, string $berkas, array $kiri, array $atas, array $kanan, array $bawah, int $lebar, int $tinggi): array
    {
        $nama = 'image'.++$this->gambar.'.'.(pathinfo($berkas, PATHINFO_EXTENSION) === 'png' ? 'png' : 'jpeg');
        $this->bagian["xl/media/{$nama}"] = Storage::disk('local')->get($berkas);
        $titik = fn (array $k, array $b) => "<xdr:col>{$k[0]}</xdr:col><xdr:colOff>{$k[1]}</xdr:colOff><xdr:row>{$b[0]}</xdr:row><xdr:rowOff>{$b[1]}</xdr:rowOff>";

        return [
            "<xdr:twoCellAnchor editAs=\"oneCell\"><xdr:from>{$titik($kiri, $atas)}</xdr:from><xdr:to>{$titik($kanan, $bawah)}</xdr:to><xdr:pic><xdr:nvPicPr><xdr:cNvPr id=\"".($id + 1)."\" name=\"Picture {$id}\"/><xdr:cNvPicPr><a:picLocks noChangeAspect=\"1\"/></xdr:cNvPicPr></xdr:nvPicPr>"
                ."<xdr:blipFill><a:blip r:embed=\"rId{$id}\"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$lebar}\" cy=\"{$tinggi}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:twoCellAnchor>",
            "<Relationship Id=\"rId{$id}\" Type=\"".self::REL."/image\" Target=\"../media/{$nama}\"/>",
        ];
    }

    /** @param list<array{string, string}> $gambar */
    private function drawing(int $n, array $gambar): string
    {
        $relasi = fn (string $isi) => self::XML.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$isi.'</Relationships>';
        $this->bagian["xl/drawings/drawing{$n}.xml"] = self::XML.'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="'.self::REL.'">'.implode('', array_column($gambar, 0)).'</xdr:wsDr>';
        $this->bagian["xl/drawings/_rels/drawing{$n}.xml.rels"] = $relasi(implode('', array_column($gambar, 1)));
        $this->bagian["xl/worksheets/_rels/sheet{$n}.xml.rels"] = $relasi('<Relationship Id="rId1" Type="'.self::REL."/drawing\" Target=\"../drawings/drawing{$n}.xml\"/>");

        return '<drawing r:id="rId1"/>';
    }
}
