<?php

namespace App\Services\IpAddress;

use App\Models\IpHost;
use App\Models\IpSubnet;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;

/** Impor hostname dari Excel / CSV, misalnya hasil export phpIPAM. Aturannya sama dengan import di portal dev.jwi.id. */
class ImporHostname
{
    /** Judul kolom yang dikenali; urutannya di file bebas dan kolom lain diabaikan. */
    private const KOLOM = [
        'ip' => ['ipaddress', 'ip', 'ipaddr', 'alamatip'],
        'hostname' => ['hostname', 'namahost', 'host'],
        'deskripsi' => ['description', 'deskripsi', 'keterangan'],
    ];

    /**
     * @return array{subnet: ?string, baris: list<array{no: int, ip: string, hostname: string, deskripsi: string}>} subnet = yang tertulis di file
     *
     * @throws RuntimeException dengan pesan untuk pengguna
     */
    public static function baca(string $berkas, string $jenis): array
    {
        try {
            $pembaca = IOFactory::createReader($jenis === 'csv' ? 'Csv' : IOFactory::identify($berkas, ['Xls', 'Xlsx']));
            $pembaca->setReadDataOnly(true);
            $buku = $pembaca->load($berkas);
        } catch (Throwable) {
            throw new RuntimeException(__('File tidak bisa dibaca. Pastikan file Excel / CSV tidak rusak.'));
        }

        $baris = [];
        $subnet = null;
        $ketemu = false;
        foreach ($buku->getAllSheets() as $lembar) {
            $akhir = $lembar->getHighestDataRow();
            [$kepala, $kolom] = self::kepala($lembar, $akhir);
            if (! $kepala) {
                continue;
            }
            $ketemu = true;
            // phpIPAM menulis alamat subnetnya di atas judul kolom: dipakai untuk memperingatkan salah subnet.
            for ($r = 1; $r < $kepala && $subnet === null; $r++) {
                $subnet = Subnet::rapikan(self::teks($lembar, 1, $r));
            }
            for ($r = $kepala + 1; $r <= $akhir; $r++) {
                $b = [
                    'ip' => strtolower(str_replace(' ', '', self::teks($lembar, $kolom['ip'], $r))),
                    'hostname' => self::teks($lembar, $kolom['hostname'], $r),
                    'deskripsi' => isset($kolom['deskripsi']) ? self::teks($lembar, $kolom['deskripsi'], $r) : '',
                ];
                if (implode('', $b) !== '') {
                    $baris[] = ['no' => $r] + $b;
                }
            }
        }
        $buku->disconnectWorksheets();

        if (! $ketemu) {
            throw new RuntimeException(__('Kolom "ip address" dan "hostname" tidak ditemukan. Pastikan baris judul kolom ikut di file.'));
        }
        if (! $baris) {
            throw new RuntimeException(__('File ini tidak berisi data IP address (hanya judul kolom).'));
        }

        return ['subnet' => $subnet, 'baris' => $baris];
    }

    /** @return array{int, array<string, int>} baris judul kolom (0 = tidak ada) dan letak kolomnya */
    private static function kepala(Worksheet $lembar, int $akhir): array
    {
        $lebar = min(200, Coordinate::columnIndexFromString($lembar->getHighestDataColumn()));
        for ($r = 1; $r <= min(20, $akhir); $r++) {
            $kolom = [];
            for ($c = 1; $c <= $lebar; $c++) {
                $judul = preg_replace('/[^a-z0-9]/', '', strtolower(self::teks($lembar, $c, $r)));
                foreach (self::KOLOM as $k => $nama) {
                    if (! isset($kolom[$k]) && in_array($judul, $nama, true)) {
                        $kolom[$k] = $c;
                    }
                }
            }
            if (isset($kolom['ip'], $kolom['hostname'])) {
                return [$r, $kolom];
            }
        }

        return [0, []];
    }

    private static function teks(Worksheet $lembar, int $kolom, int $baris): string
    {
        $v = $lembar->getCell([$kolom, $baris])->getValue();
        if ($v instanceof RichText) {
            $v = $v->getPlainText();
        }
        // Angka panjang seperti ID pelanggan jangan sampai menjadi 2.13E+15.
        if (is_float($v) && floor($v) === $v && abs($v) < 1e20) {
            $v = sprintf('%.0f', $v);
        }

        return trim(preg_replace('/\s+/u', ' ', mb_scrub((string) $v)));
    }

    /**
     * Memberi status tiap baris: baru | ubah | lewati | tolak, beserta alasannya.
     *
     * @return list<array{no: int, ip: string, hostname: string, deskripsi: string, status: string, alasan: string, id: ?int}>
     */
    public static function periksa(array $baris, IpSubnet $subnet, bool $perbarui): array
    {
        $ada = IpHost::where('subnet_id', $subnet->id)->get()->keyBy('ip_address');
        $dilihat = [];

        return array_map(function (array $b) use ($subnet, $perbarui, $ada, &$dilihat) {
            $hasil = function (string $status, string $alasan = '', array $lain = []) use (&$b, $ada) {
                return $lain + $b + ['status' => $status, 'alasan' => $alasan, 'id' => $ada->get($b['ip'])?->id];
            };
            if (! filter_var($b['ip'], FILTER_VALIDATE_IP)) {
                return $hasil('tolak', __($b['ip'] === '' ? 'IP address kosong' : 'IP address tidak valid'));
            }
            $b['ip'] = inet_ntop(inet_pton($b['ip']));
            $khusus = Subnet::khusus($subnet->subnet, $b['ip']);
            $tolak = match (true) {
                ! Subnet::memuat($subnet->subnet, $b['ip']) => __('Di luar subnet :x', ['x' => $subnet->subnet]),
                $khusus !== null => __('Alamat :x', ['x' => $khusus]),
                $b['hostname'] === '' && $b['deskripsi'] === '' => __('Hostname & description kosong'),
                mb_strlen($b['hostname']) > 150 => __('Hostname lebih dari 150 karakter'),
                isset($dilihat[$b['ip']]) => __('IP dobel di file (baris :n)', ['n' => $dilihat[$b['ip']]]),
                default => null,
            };
            if ($tolak !== null) {
                return $hasil('tolak', $tolak);
            }
            $dilihat[$b['ip']] = $b['no'];

            $lama = $ada->get($b['ip']);
            if (! $lama) {
                return $hasil('baru');
            }
            $isiLama = implode(' / ', array_filter([$lama->hostname, (string) $lama->deskripsi], strlen(...)));
            if (! $perbarui) {
                return $hasil('lewati', __('Sudah ada: :x', ['x' => $isiLama]));
            }
            // Yang kosong di file tidak menghapus isi yang sudah ada.
            $isi = ['hostname' => $b['hostname'] !== '' ? $b['hostname'] : $lama->hostname, 'deskripsi' => $b['deskripsi'] !== '' ? $b['deskripsi'] : (string) $lama->deskripsi];

            return $isi === ['hostname' => $lama->hostname, 'deskripsi' => (string) $lama->deskripsi]
                ? $hasil('lewati', __('Sudah sama'), $isi)
                : $hasil('ubah', __('Menggantikan: :x', ['x' => $isiLama]), $isi);
        }, $baris);
    }

    /** Menyimpan baris berstatus baru dan ubah; gagal satu = tidak ada yang tersimpan. */
    public static function simpan(array $baris, IpSubnet $subnet): void
    {
        DB::transaction(function () use ($baris, $subnet) {
            $kini = now()->format('Y-m-d H:i:s');
            $baru = [];
            foreach ($baris as $b) {
                $isi = ['hostname' => $b['hostname'], 'deskripsi' => $b['deskripsi'] !== '' ? $b['deskripsi'] : null];
                if ($b['status'] === 'baru') {
                    $baru[] = ['subnet_id' => $subnet->id, 'ip_address' => $b['ip'], 'created_at' => $kini, 'updated_at' => $kini] + $isi;
                } elseif ($b['status'] === 'ubah') {
                    IpHost::whereKey($b['id'])->update($isi);
                }
            }
            foreach (array_chunk($baru, 200) as $bagian) {
                IpHost::insert($bagian);
            }
        });
    }
}
