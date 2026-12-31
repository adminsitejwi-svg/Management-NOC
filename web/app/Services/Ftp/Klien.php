<?php

namespace App\Services\Ftp;

use DateTimeImmutable;
use DateTimeZone;
use FTP\Connection;
use phpseclib3\Net\SFTP;
use Throwable;

/**
 * Koneksi FTP Client: ftp, ftps (FTP + TLS eksplisit), dan sftp (SSH, lewat phpseclib).
 * Semua alamat memakai "/" dan selalu dari akar, misalnya /backup/2026.
 */
class Klien
{
    public const PROTOKOL = ['ftp' => 'FTP', 'ftps' => 'FTPS (FTP + SSL)', 'sftp' => 'SFTP (SSH)'];

    public const PORT = ['ftp' => 21, 'ftps' => 21, 'sftp' => 22];

    /** Detik menunggu server menjawab saat menyambung, dan sesudahnya. */
    private const TUNGGU_SAMBUNG = 15;

    private const TUNGGU = 60;

    private Connection|SFTP|null $koneksi = null;

    /** @param array{protokol: string, host: string, port: int, username: string, password: string, pasif: bool} $atur */
    public function __construct(private array $atur) {}

    public function __destruct()
    {
        if ($this->koneksi instanceof SFTP) {
            $this->koneksi->disconnect();
        } elseif ($this->koneksi) {
            @ftp_close($this->koneksi);
        }
    }

    /** SFTP memakai phpseclib; FTP dan FTPS memerlukan ekstensi ftp di PHP. */
    public static function tersedia(string $protokol): bool
    {
        return $protokol === 'sftp' || function_exists($protokol === 'ftps' ? 'ftp_ssl_connect' : 'ftp_connect');
    }

    /** Alamat rapi: diawali "/", tanpa "//", ".", "..", atau karakter kendali. */
    public static function alamat(string $alamat): string
    {
        $hasil = [];
        foreach (explode('/', preg_replace('/[\x00-\x1F]/', '', $alamat)) as $bagian) {
            if ($bagian === '..') {
                array_pop($hasil);
            } elseif ($bagian !== '' && $bagian !== '.') {
                $hasil[] = $bagian;
            }
        }

        return '/'.implode('/', $hasil);
    }

    public static function gabung(string $folder, string $nama): string
    {
        return self::alamat($folder.'/'.$nama);
    }

    /** Nama terakhir dari alamat; basename() bergantung pada sistem operasi. */
    public static function nama(string $alamat): string
    {
        return substr(strrchr(self::alamat($alamat), '/'), 1);
    }

    public static function induk(string $alamat): string
    {
        return self::alamat($alamat.'/..');
    }

    public function sambung(): static
    {
        ['protokol' => $protokol, 'host' => $host, 'port' => $port, 'username' => $username, 'password' => $password] = $this->atur;
        $tujuan = ['a' => "{$host}:{$port}"];
        if (! self::tersedia($protokol)) {
            throw new GalatFtp(__('Ekstensi FTP di PHP server belum aktif, jadi FTP dan FTPS belum bisa dipakai.'));
        }

        if ($protokol === 'sftp') {
            try {
                $sftp = new SFTP($host, $port, self::TUNGGU_SAMBUNG);
                $masuk = $sftp->login($username, $password);
            } catch (Throwable) {
                throw new GalatFtp(__('Tidak dapat terhubung ke :a. Periksa IP / hostname, port, dan jaringannya.', $tujuan));
            }
            if (! $masuk) {
                throw new GalatFtp($sftp->isConnected() ? __('Login gagal: username atau password salah.') : __('Tidak dapat terhubung ke :a. Periksa IP / hostname, port, dan jaringannya.', $tujuan));
            }
            $sftp->setTimeout(self::TUNGGU);
            $this->koneksi = $sftp;

            return $this;
        }

        $ftp = $protokol === 'ftps' ? @ftp_ssl_connect($host, $port, self::TUNGGU_SAMBUNG) : @ftp_connect($host, $port, self::TUNGGU_SAMBUNG);
        if (! $ftp) {
            throw new GalatFtp(__('Tidak dapat terhubung ke :a. Periksa IP / hostname, port, dan jaringannya.', $tujuan));
        }
        $this->koneksi = $ftp;
        if (! @ftp_login($ftp, $username, $password)) {
            throw new GalatFtp($protokol === 'ftps' ? __('Login gagal: username atau password salah, atau server tidak mendukung SSL.') : __('Login gagal: username atau password salah.'));
        }
        // Server di belakang NAT sering menyebut IP lokalnya: sambungan data selalu ke host yang sama.
        ftp_set_option($ftp, FTP_USEPASVADDRESS, false);
        @ftp_pasv($ftp, $this->atur['pasif']);

        return $this;
    }

    /** Folder tempat akun ini masuk. */
    public function folderAwal(): string
    {
        return self::alamat((string) ($this->koneksi instanceof SFTP ? $this->koneksi->pwd() : @ftp_pwd($this->koneksi)));
    }

    /**
     * Isi folder, folder lebih dulu.
     *
     * @return list<array{nama: string, tipe: 'folder'|'file'|'tautan', ukuran: int, waktu: ?int, izin: string}>
     */
    public function isi(string $folder): array
    {
        $folder = self::alamat($folder);
        $isi = $this->koneksi instanceof SFTP ? $this->isiSftp($folder) : $this->isiFtp($folder);
        $isi = array_values(array_filter($isi, fn (array $i) => ! in_array($i['nama'], ['.', '..'], true)));
        usort($isi, fn (array $a, array $b) => ($b['tipe'] === 'folder') <=> ($a['tipe'] === 'folder') ?: strnatcasecmp($a['nama'], $b['nama']));

        return $isi;
    }

    private function isiSftp(string $folder): array
    {
        $isi = $this->koneksi->rawlist($folder);
        if (! is_array($isi)) {
            throw $this->tidakTerbuka($folder);
        }

        return array_map(fn ($nama, array $a) => [
            'nama' => (string) $nama,
            'tipe' => [2 => 'folder', 3 => 'tautan'][$a['type'] ?? 1] ?? 'file',
            'ukuran' => (int) ($a['size'] ?? 0),
            'waktu' => isset($a['mtime']) ? (int) $a['mtime'] : null,
            'izin' => isset($a['mode']) ? substr(sprintf('%04o', $a['mode']), -4) : '',
        ], array_keys($isi), $isi);
    }

    private function isiFtp(string $folder): array
    {
        // MLSD formatnya baku; server lama hanya punya LIST gaya Unix atau Windows.
        $mlsd = @ftp_mlsd($this->koneksi, $folder);
        if (is_array($mlsd)) {
            $mlsd = array_filter($mlsd, fn (array $a) => ! in_array(strtolower($a['type'] ?? ''), ['cdir', 'pdir'], true));

            return array_map(function (array $a) {
                $tipe = strtolower($a['type'] ?? '');
                $waktu = DateTimeImmutable::createFromFormat('YmdHis', substr($a['modify'] ?? '', 0, 14), new DateTimeZone('UTC'));

                return [
                    'nama' => (string) $a['name'],
                    'tipe' => $tipe === 'dir' ? 'folder' : (str_contains($tipe, 'link') ? 'tautan' : 'file'),
                    'ukuran' => (int) ($a['size'] ?? 0),
                    'waktu' => $waktu ? $waktu->getTimestamp() : null,
                    'izin' => $a['unix.mode'] ?? $a['UNIX.mode'] ?? '',
                ];
            }, $mlsd);
        }

        // Masuk dulu ke foldernya: LIST dengan nama yang berisi spasi ditolak sebagian server.
        $baris = @ftp_chdir($this->koneksi, $folder) ? @ftp_rawlist($this->koneksi, '.') : false;
        if ($baris === false) {
            throw $this->tidakTerbuka($folder);
        }

        return self::bacaList($baris);
    }

    /** Jawaban LIST gaya Unix ("drwxr-xr-x 2 user grup 4096 Nov 14 10:00 nama") dan Windows ("11-14-26  10:00AM  <DIR>  nama"). */
    public static function bacaList(array $baris): array
    {
        $hasil = [];
        foreach ($baris as $b) {
            if (preg_match('/^([\-dlbcps])([rwxsStT\-]{9})\S*\s+\d+\s+\S+\s+\S+\s+(\d+)\s+(\w{3}\s+\d{1,2}\s+(?:\d{1,2}:\d{2}|\d{4}))\s(.+)$/', $b, $m)) {
                $hasil[] = [
                    'nama' => $m[1] === 'l' ? explode(' -> ', $m[5])[0] : $m[5],
                    'tipe' => ['d' => 'folder', 'l' => 'tautan'][$m[1]] ?? 'file',
                    'ukuran' => (int) $m[3],
                    'waktu' => self::waktu($m[4]),
                    'izin' => $m[2],
                ];
            } elseif (preg_match('/^(\d{2})-(\d{2})-(\d{2,4})\s+(\d{1,2}:\d{2}[AP]M)\s+(<DIR>|\d+)\s+(.+)$/i', $b, $m)) {
                $folder = strtoupper($m[5]) === '<DIR>';
                $hasil[] = [
                    'nama' => $m[6],
                    'tipe' => $folder ? 'folder' : 'file',
                    'ukuran' => $folder ? 0 : (int) $m[5],
                    'waktu' => self::waktu("{$m[1]}/{$m[2]}/".substr('20'.$m[3], -4)." {$m[4]}"),
                    'izin' => '',
                ];
            }
        }

        return $hasil;
    }

    /** LIST tidak menyebut zona waktu (dianggap WIB), dan tahunnya hilang untuk file yang belum lama. */
    private static function waktu(string $teks): ?int
    {
        // "Nov 14 2025" tanpa jam: diberi 00:00, supaya tahunnya tidak dibaca sebagai jam.
        $teks = preg_replace('/^(\w{3}\s+\d{1,2})\s+(\d{4})$/', '$1 $2 00:00', $teks);
        try {
            $waktu = new DateTimeImmutable($teks, new DateTimeZone('Asia/Jakarta'));
        } catch (Throwable) {
            return null;
        }

        return ($waktu->getTimestamp() > time() + 86400 ? $waktu->modify('-1 year') : $waktu)->getTimestamp();
    }

    private function adaFolder(string $folder): bool
    {
        return $this->koneksi instanceof SFTP ? $this->koneksi->is_dir($folder) : @ftp_chdir($this->koneksi, $folder);
    }

    /** Buat folder beserta folder induknya kalau belum ada. */
    public function buatFolder(string $folder): void
    {
        $folder = self::alamat($folder);
        if ($folder === '/' || $this->adaFolder($folder)) {
            return;
        }
        $this->buatFolder(self::induk($folder));
        if (! ($this->koneksi instanceof SFTP ? $this->koneksi->mkdir($folder) : @ftp_mkdir($this->koneksi, $folder))) {
            throw new GalatFtp(__('Folder :a tidak dapat dibuat. Periksa izin akun FTP-nya.', ['a' => $folder]));
        }
    }

    /** Folder induknya dibuat otomatis; file yang sudah ada ditimpa. */
    public function unggah(string $lokal, string $tujuan): void
    {
        $tujuan = self::alamat($tujuan);
        $this->buatFolder(self::induk($tujuan));
        if (! ($this->koneksi instanceof SFTP ? $this->koneksi->put($tujuan, $lokal, SFTP::SOURCE_LOCAL_FILE) : @ftp_put($this->koneksi, $tujuan, $lokal))) {
            throw new GalatFtp(__(':a gagal diunggah. Periksa izin tulis dan ruang disk server FTP.', ['a' => self::nama($tujuan)]));
        }
    }

    public function unduh(string $asal, string $lokal): void
    {
        $asal = self::alamat($asal);
        if (! ($this->koneksi instanceof SFTP ? $this->koneksi->get($asal, $lokal) : @ftp_get($this->koneksi, $lokal, $asal))) {
            throw new GalatFtp(__(':a gagal diunduh.', ['a' => self::nama($asal)]));
        }
    }

    /** Hapus file, atau folder beserta seluruh isinya. Tautan hanya dihapus tautannya. */
    public function hapus(string $alamat, bool $folder): void
    {
        $alamat = self::alamat($alamat);
        if ($alamat === '/') {
            throw new GalatFtp(__('Folder paling atas tidak boleh dihapus.'));
        }
        if ($folder) {
            foreach ($this->isi($alamat) as $i) {
                $this->hapus(self::gabung($alamat, $i['nama']), $i['tipe'] === 'folder');
            }
        }
        if ($this->koneksi instanceof SFTP) {
            $ok = $folder ? $this->koneksi->rmdir($alamat) : $this->koneksi->delete($alamat, false);
        } else {
            // Sebagian server menolak menghapus folder yang sedang dibuka.
            $ok = $folder ? @ftp_chdir($this->koneksi, self::induk($alamat)) && @ftp_rmdir($this->koneksi, $alamat) : @ftp_delete($this->koneksi, $alamat);
        }
        if (! $ok) {
            throw new GalatFtp(__(':a gagal dihapus. Periksa izin akun FTP-nya.', ['a' => self::nama($alamat)]));
        }
    }

    public function gantiNama(string $dari, string $ke): void
    {
        // Banyak server FTP diam-diam menimpa file yang namanya sama.
        if (in_array(self::nama($ke), array_column($this->isi(self::induk($ke)), 'nama'), true)) {
            throw new GalatFtp(__('Nama ":a" sudah dipakai di folder ini.', ['a' => self::nama($ke)]));
        }
        if (! ($this->koneksi instanceof SFTP ? $this->koneksi->rename($dari, $ke) : @ftp_rename($this->koneksi, $dari, $ke))) {
            throw new GalatFtp(__('Nama gagal diganti. Periksa izin akun FTP-nya.'));
        }
    }

    private function tidakTerbuka(string $folder): GalatFtp
    {
        return new GalatFtp($this->koneksi instanceof SFTP ? __('Folder :a tidak dapat dibuka.', ['a' => $folder]) : __('Folder :a tidak dapat dibuka. Kalau foldernya memang ada, coba ubah pilihan Mode pasif.', ['a' => $folder]));
    }
}
