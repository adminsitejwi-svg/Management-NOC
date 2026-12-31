<?php

namespace App\Services\Toko;

use App\Models\DataToko;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

/** Excel Data Toko: link bisa diklik dan foto unggahan ikut tertanam, seperti export di portal dev.jwi.id. */
class EksporToko
{
    /**
     * @param  Collection<int, DataToko>  $baris
     * @param  callable(DataToko, string): string  $alamat  alamat membuka unggahan satu kolom
     */
    public static function buat(Collection $baris, string $judul, callable $alamat): Spreadsheet
    {
        $lebar = ['tanggal' => 12, 'perusahaan' => 28, 'toko' => 9, 'branch' => 14, 'kode_toko' => 12, 'nama_toko' => 26, 'sharelock_tikor_alamat' => 40];
        $kolom = ['no' => ['No', 6]];
        foreach (DataToko::UMUM as $k => $nama) {
            $kolom[$k] = [__($nama), $lebar[$k] ?? 20];
        }
        $kolom['koneksi'] = [__('Koneksi'), 18];
        foreach (DataToko::ISIAN as $k => $i) {
            $kolom[$k] = [__($i[3]), $lebar[$k] ?? 22];
        }
        $kolom['titik'] = [__('Titik Koordinat'), 26];

        $buku = new Spreadsheet;
        $lembar = $buku->getActiveSheet()->setTitle(mb_substr($judul, 0, 31));
        $akhir = Coordinate::stringFromColumnIndex(count($kolom));
        $lembar->setCellValue('A1', $judul)->mergeCells("A1:{$akhir}1");
        $lembar->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 14], 'alignment' => ['horizontal' => 'center']]);
        foreach (array_values($kolom) as $i => [$nama, $l]) {
            $lembar->setCellValue([$i + 1, 2], $nama);
            $lembar->getColumnDimensionByColumn($i + 1)->setWidth($l);
        }

        $gayaLink = ['font' => ['color' => ['rgb' => '0563C1'], 'underline' => 'single']];
        $dok = DataToko::kolomDok();
        foreach ($baris->values() as $n => $b) {
            $r = $n + 3;
            foreach (array_keys($kolom) as $i => $k) {
                $sel = Coordinate::stringFromColumnIndex($i + 1).$r;
                $v = trim((string) match ($k) {
                    'no' => $n + 1, 'koneksi' => DataToko::BAGIAN[$b->kategori]['nama'] ?? $b->kategori, 'titik' => $b->teksTitik(), default => $b->$k,
                });
                if ($k === 'no') {
                    $lembar->setCellValue($sel, $n + 1);

                    continue;
                }
                if ($v === '') {
                    continue;
                }
                $link = null;
                if (in_array($k, $dok, true) && $b::berkas($v)) {
                    $link = $alamat($b, $k);
                    if (preg_match('/\.(jpe?g|png)$/', $v) && Storage::disk('local')->exists($v)) {
                        (new Drawing)->setPath(Storage::disk('local')->path($v))->setHeight(70)->setCoordinates($sel)->setOffsetX(4)->setOffsetY(4)->setWorksheet($lembar);
                        $lembar->getRowDimension($r)->setRowHeight(60);
                        $lembar->getCell($sel)->getHyperlink()->setUrl($link); // klik selnya = membuka foto aslinya

                        continue;
                    }
                    $v = __('Unduh').' '.basename($v);
                } elseif ($k === 'titik') {
                    $link = 'https://www.google.com/maps?q='.$b->latitude.','.$b->longitude;
                } elseif (preg_match('~^https?://\S+$~i', $v)) {
                    $link = $v;
                }
                // Sebagai teks: nomor HP dan ICCID tidak menjadi 6.21E+17, dan isian berawalan "=" tidak menjadi rumus.
                $lembar->setCellValueExplicit($sel, $v, DataType::TYPE_STRING);
                if ($link !== null) {
                    $lembar->getCell($sel)->getHyperlink()->setUrl($link);
                    $lembar->getStyle($sel)->applyFromArray($gayaLink);
                }
            }
        }

        $bawah = $baris->count() + 2;
        $lembar->getStyle("A2:{$akhir}2")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '04A9F5']], 'alignment' => ['vertical' => 'center', 'wrapText' => true],
        ]);
        $lembar->getStyle("A3:{$akhir}".max(3, $bawah))->getAlignment()->setVertical('top')->setWrapText(true);
        $lembar->getStyle("A2:{$akhir}{$bawah}")->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('E0E0E0');
        $lembar->freezePane('A3');

        return $buku;
    }
}
