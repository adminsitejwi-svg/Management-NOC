<?php

namespace App\Services\Toko;

use App\Models\DataToko;
use DateTime;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;

/** Membaca Excel Data Toko (jawaban Google Form atau hasil export halaman ini). Kolom dikenali dari judulnya, jadi urutannya bebas. */
class ImporToko
{
    /** Kolom => pola judulnya (huruf kecil, tanpa spasi dan tanda baca); yang cocok lebih dulu yang dipakai. */
    private const KOLOM = [
        'timestamp' => '^timestamp$', 'nama_pengisi' => 'namapengisi', 'tanggal' => '^tanggal$', 'toko' => '^toko$', 'branch' => 'branch',
        'kode_toko' => 'kodetoko', 'nama_toko' => 'namatoko', 'foto_sn_fortigate' => 'fortigate', 'id_pelanggan_fo' => 'idpelanggan', 'sn_ont_fo' => 'snont',
        'tipe_modem_gsm_1' => 'tipemodemgsm1', 'foto_imei_modem_1' => 'imeimodem1', 'msisdn_modem_1' => 'msisdn.*modem1', 'iccid_modem_1' => 'iccid.*modem1',
        'tipe_modem_gsm_2' => 'tipemodemgsm2', 'foto_imei_modem_2' => 'imeimodem2', 'msisdn_modem_2' => 'msisdn.*modem2', 'iccid_modem_2' => 'iccid.*modem2',
        'titik' => 'titikkoordinat', 'sharelock_tikor_alamat' => 'sharelock|tikor', 'kategori_koneksi_vsat' => 'kategorikoneksi',
        'nama_vendor' => 'namavendor', 'nomor_inet' => 'nom[oe]rinet', 'kategori_produk' => 'kategoriproduk',
    ];

    /**
     * @param  class-string<DataToko>  $model
     * @return array{list<array<string, mixed>>, list<string>} [baris siap simpan, keterangan baris yang dilewati]
     *
     * @throws RuntimeException dengan pesan untuk pengguna
     */
    public static function baca(string $berkas, string $model): array
    {
        try {
            $pembaca = IOFactory::createReader(IOFactory::identify($berkas, ['Xls', 'Xlsx']));
            $pembaca->setReadDataOnly(true);
            $buku = $pembaca->load($berkas);
        } catch (Throwable) {
            throw new RuntimeException(__('File Excel tidak bisa dibaca.'));
        }
        [$lembar, $kepala, $kolom] = self::kepala($buku->getAllSheets());
        foreach (['toko', 'nama_toko'] as $k) {
            isset($kolom[$k]) || throw new RuntimeException(__('Kolom ":a" tidak ditemukan di file.', ['a' => mb_strtoupper(DataToko::UMUM[$k])]));
        }

        $data = $lewat = [];
        $akhir = $lembar->getHighestDataRow();
        for ($r = $kepala + 1; $r <= $akhir; $r++) {
            $isi = [];
            foreach (array_keys(self::KOLOM) as $k) {
                $isi[$k] = isset($kolom[$k]) ? self::teks($lembar, $kolom[$k], $r) : '';
            }
            if ($isi['kode_toko'] === '') {
                continue; // baris kosong
            }
            $ket = ['r' => $r, 'k' => $isi['kode_toko'], 't' => $isi['toko']];
            if (! str_contains(mb_strtolower($isi['toko']), mb_strtolower($model::TOKO))) {
                $lewat[] = __('Baris :r (:k): toko ":t", bukan :m', $ket + ['m' => $model::TOKO]);

                continue;
            }
            $isi['tanggal'] = self::tanggal($isi['tanggal']) ?? self::tanggal($isi['timestamp']);
            if ($isi['tanggal'] === null) {
                $lewat[] = __('Baris :r (:k): tanggal tidak terbaca', $ket);

                continue;
            }
            $data[] = self::rapikan($isi, $model);
        }
        $data || throw new RuntimeException(__('Tidak ada data toko yang bisa dibaca dari sheet ":a".', ['a' => trim($lembar->getTitle())]).($lewat ? ' '.$lewat[0] : ''));

        $titik = TitikLokasi::cariBanyak(array_map(fn (array $d) => TitikLokasi::dariAngka($d['titik']) ? $d['titik'] : $d['sharelock_tikor_alamat'], $data));
        foreach ($data as $i => $d) {
            unset($data[$i]['titik']);
            [$data[$i]['latitude'], $data[$i]['longitude']] = $titik[$i] ?? [null, null];
        }

        return [$data, $lewat];
    }

    /** @param class-string<DataToko> $model */
    private static function rapikan(array $isi, string $model): array
    {
        $isi['toko'] = $model::TOKO;
        unset($isi['timestamp']);
        foreach (['nama_pengisi' => 100, 'branch' => 100, 'kode_toko' => 50, 'nama_toko' => 150] as $k => $maks) {
            $isi[$k] = mb_substr($isi[$k], 0, $maks);
        }
        foreach (DataToko::ISIAN as $k => [, $jenis, $maks]) {
            if ($jenis === 'area') {
                continue;
            }
            $v = mb_substr($isi[$k], 0, $maks);
            // Nomor HP yang tersimpan sebagai angka kehilangan angka 0 di depan.
            $v = str_starts_with($k, 'msisdn') && preg_match('/^8\d{7,13}$/', $v) ? '0'.$v : $v;
            // Isi file tidak boleh menunjuk unggahan milik baris lain.
            $isi[$k] = $v === '' || ($jenis === 'dok' && $model::berkas($v)) ? null : $v;
        }

        return $isi;
    }

    /**
     * @param  list<Worksheet>  $semua
     * @return array{Worksheet, int, array<string, int>} lembar, baris judul kolom, dan letak kolomnya
     */
    private static function kepala(array $semua): array
    {
        foreach ($semua as $lembar) {
            $lebar = min(200, Coordinate::columnIndexFromString($lembar->getHighestDataColumn()));
            for ($r = 1; $r <= min(10, $lembar->getHighestDataRow()); $r++) {
                $kolom = [];
                for ($c = 1; $c <= $lebar; $c++) {
                    $judul = (string) preg_replace('/[^a-z0-9]/', '', strtolower(self::teks($lembar, $c, $r)));
                    foreach (self::KOLOM as $k => $pola) {
                        if (! isset($kolom[$k]) && preg_match("/{$pola}/", $judul)) {
                            $kolom[$k] = $c;
                            break;
                        }
                    }
                }
                if (isset($kolom['kode_toko'])) {
                    return [$lembar, $r, $kolom];
                }
            }
        }
        throw new RuntimeException(__('Kolom "KODE TOKO" tidak ditemukan di file. Pastikan baris judul kolom ikut di file.'));
    }

    public static function teks(Worksheet $lembar, int $kolom, int $baris): string
    {
        $v = $lembar->getCell([$kolom, $baris])->getValue();
        $v = $v instanceof RichText ? $v->getPlainText() : $v;
        // Angka panjang (MSISDN, ICCID, ID pelanggan) jangan sampai menjadi 6.21E+17.
        $v = is_float($v) && floor($v) === $v && abs($v) < 1e20 ? sprintf('%.0f', $v) : $v;

        return trim((string) preg_replace('/\s+/u', ' ', mb_scrub((string) $v)));
    }

    public static function tanggal(string $v): ?string
    {
        if (is_numeric($v) && $v > 0 && $v < 200000) {
            return Date::excelToDateTimeObject((float) $v)->format('Y-m-d');
        }
        foreach (['n/j/Y', 'n/j/Y H:i:s', 'd/m/Y', 'Y-m-d', 'Y-m-d H:i:s'] as $f) {
            $d = DateTime::createFromFormat('!'.$f, $v);
            if ($d && $d->format($f) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }
}
