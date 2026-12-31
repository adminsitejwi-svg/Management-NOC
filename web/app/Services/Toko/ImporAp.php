<?php

namespace App\Services\Toko;

use App\Models\DataAp;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

/** Membaca Excel Data AP: unduhan Google Sheet (kode dan nama toko satu kolom) atau hasil export halaman ini. */
class ImporAp
{
    /** Kolom => pola judulnya (huruf kecil, tanpa spasi dan tanda baca). Satu kolom file boleh mengisi dua kolom, misalnya whitelist. */
    private const KOLOM = [
        'timestamp' => '^timestamp$', 'tanggal' => '^tanggal$', 'nama_support' => 'namasupport', 'toko' => '^toko$', 'gabung' => '^kodedannamatoko', 'kode_toko' => '^kodetoko', 'nama_toko' => '^namatoko',
        'merk' => '^merk', 'sn_ap' => '^snap', 'link_kondisi' => '^fotokondisi', 'link_sn' => '^fotosn', 'whitelist_edc' => 'whit.*edc', 'whitelist_pdt' => 'whit.*pdt',
        'ip' => '^ip', 'status_remote' => '^statusremote', 'keterangan' => '^(keterangan|column2)$',
    ];

    /**
     * @param  string  $toko  dipakai bila barisnya tidak menyebut Alfamidi atau Lawson
     * @return array{list<array<string, mixed>>, list<string>} [baris siap simpan, keterangan baris yang dilewati]
     *
     * @throws RuntimeException dengan pesan untuk pengguna
     */
    public static function baca(string $berkas, string $toko): array
    {
        try {
            $pembaca = IOFactory::createReader(IOFactory::identify($berkas, ['Xls', 'Xlsx']));
            $pembaca->setReadDataOnly(true);
            $semua = $pembaca->load($berkas)->getAllSheets();
        } catch (Throwable) {
            throw new RuntimeException(__('File Excel tidak bisa dibaca.'));
        }
        [$lembar, $kepala, $kolom] = self::kepala($semua);

        $data = $lewat = [];
        for ($r = $kepala + 1; $r <= $lembar->getHighestDataRow(); $r++) {
            $isi = array_map(fn (int $c) => ImporToko::teks($lembar, $c, $r), $kolom) + array_fill_keys(array_keys(self::KOLOM), '');
            $asal = $isi['kode_toko'] !== '' ? $isi['kode_toko'] : $isi['gabung'];
            if ($asal === '') {
                continue; // baris kosong atau catatan di bawah tabel
            }
            [$tokoBaris, $kode, $nama] = $isi['kode_toko'] !== '' ? ['', mb_strtoupper($isi['kode_toko']), $isi['nama_toko']] : self::pisah($asal);
            $tanggal = ImporToko::tanggal($isi['tanggal']) ?? ImporToko::tanggal($isi['timestamp']);
            if ($kode === '' || $tanggal === null) {
                $lewat[] = __($kode === '' ? 'Baris :r (:k): kode toko tidak terbaca' : 'Baris :r (:k): tanggal tidak terbaca', ['r' => $r, 'k' => $asal]);

                continue;
            }
            [$ip, $port] = self::ip($isi['ip']);
            $link = fn (string $v) => preg_match('~^https?://\S+$~i', $v) && ! str_starts_with($v, route('data-ap').'/') ? mb_substr($v, 0, 500) : null;
            $data[] = [
                'tanggal' => $tanggal,
                'nama_support' => mb_substr($isi['nama_support'], 0, 100),
                'toko' => self::toko($isi['toko']) ?? self::toko($tokoBaris) ?? $toko,
                'kode_toko' => mb_substr($kode, 0, 50),
                'nama_toko' => mb_substr($nama, 0, 150),
                'merk' => mb_substr($isi['merk'], 0, 100),
                'sn_ap' => mb_substr($isi['sn_ap'], 0, 100),
                'link_kondisi' => $link($isi['link_kondisi']),
                'link_sn' => $link($isi['link_sn']),
                'whitelist_edc' => self::ya($isi['whitelist_edc']),
                'whitelist_pdt' => self::ya($isi['whitelist_pdt']),
                'ip' => $ip,
                'port' => $port,
                'status_remote' => collect(DataAp::STATUS)->first(fn (string $s) => in_array(mb_strtolower($isi['status_remote']), [mb_strtolower($s), mb_strtolower(__($s))], true)),
                'keterangan' => mb_substr($isi['keterangan'], 0, 1000) ?: null,
            ];
        }
        $data || throw new RuntimeException(__('Tidak ada data AP yang bisa dibaca dari file.').($lewat ? ' '.$lewat[0] : ''));

        return [$data, $lewat];
    }

    /** "LAWSON 6A3E KARTINI RAYA" => ['LAWSON', '6A3E', 'KARTINI RAYA']; pemisahnya boleh spasi, - atau _. */
    public static function pisah(string $v): array
    {
        return preg_match('/^(?:(lawson|alfamidi|midi)[\s_-]+)?(?=[a-z]*\d)([a-z0-9]{3,6})(?:[\s_-]+(.*))?$/iu', trim($v), $m)
            ? [$m[1], mb_strtoupper($m[2]), trim($m[3] ?? '')]
            : ['', '', ''];
    }

    /** @return array{?string, ?int} dari "7.59.2.1:9211", boleh diawali http:// */
    public static function ip(string $v): array
    {
        $ok = preg_match('~^(?:https?://)?([\d.]+)(?::(\d{1,5}))?/?$~i', trim($v), $m) && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
        $port = (int) ($m[2] ?? 0);

        return $ok ? [$m[1], $port >= 1 && $port <= 65535 ? $port : null] : [null, null];
    }

    private static function toko(string $v): ?string
    {
        return match (true) {
            stripos($v, 'lawson') !== false => 'Lawson',
            stripos($v, 'midi') !== false => 'Alfamidi',
            default => null,
        };
    }

    private static function ya(string $v): bool
    {
        return in_array(mb_strtolower($v), ['1', 'true', 'ya', 'yes', 'sudah', 'v', '✓'], true);
    }

    private static function kepala(array $semua): array
    {
        foreach ($semua as $lembar) {
            $lebar = min(100, Coordinate::columnIndexFromString($lembar->getHighestDataColumn()));
            for ($r = 1; $r <= min(10, $lembar->getHighestDataRow()); $r++) {
                $kolom = [];
                for ($c = 1; $c <= $lebar; $c++) {
                    $judul = (string) preg_replace('/[^a-z0-9]/', '', strtolower(ImporToko::teks($lembar, $c, $r)));
                    foreach (self::KOLOM as $k => $pola) {
                        if (! isset($kolom[$k]) && preg_match("/{$pola}/", $judul)) {
                            $kolom[$k] = $c;
                        }
                    }
                }
                if ((isset($kolom['kode_toko']) || isset($kolom['gabung'])) && isset($kolom['sn_ap'])) {
                    return [$lembar, $r, $kolom];
                }
            }
        }
        throw new RuntimeException(__('Kolom kode toko dan SN AP tidak ditemukan di file. Pastikan baris judul kolom ikut di file.'));
    }
}
