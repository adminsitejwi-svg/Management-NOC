<?php

namespace App\Services\Dude;

use Closure;
use phpseclib3\Common\Functions\Strings;
use phpseclib3\Net\SFTP;
use RuntimeException;
use Throwable;

/** Server The Dude lewat SSH. Tidak pernah mengubah apa pun di MikroTik. */
class Server
{
    public const ANTREAN = 128;

    private ?SFTP $ssh = null;

    private string $folder = 'dude';

    /** @param array{host: string, port: int, user: string, sandi: string, sidik: string} $atur */
    public function __construct(private array $atur) {}

    public static function diatur(): bool
    {
        $a = config('dude');

        return $a['host'] !== '' && $a['user'] !== '' && $a['sandi'] !== '' && $a['sidik'] !== '';
    }

    /** Dibaca sebelum login, jadi password belum terkirim. */
    public function sidik(): string
    {
        $this->ssh = new SFTP($this->atur['host'], $this->atur['port'], 10);
        $this->ssh->setTimeout(30);
        $this->ssh->disableStatCache();
        try {
            $kunci = explode(' ', (string) $this->ssh->getServerPublicHostKey());
        } catch (Throwable $e) {
            throw new RuntimeException("Tidak dapat terhubung ke {$this->atur['host']}:{$this->atur['port']} ({$e->getMessage()}).");
        }
        if (count($kunci) < 2) {
            throw new RuntimeException('Kunci server SSH tidak terbaca.');
        }

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($kunci[1]), true)), '=');
    }

    public function login(): void
    {
        if ($this->atur['sidik'] === '' || ! hash_equals($this->atur['sidik'], $this->sidik())) {
            throw new RuntimeException('Kunci server SSH tidak cocok dengan DUDE_SIDIK, jadi password tidak dikirim.');
        }
        try {
            $ok = $this->ssh->login($this->atur['user'], $this->atur['sandi']);
        } catch (Throwable $e) {
            throw new RuntimeException("Login SSH gagal ({$e->getMessage()}).");
        }
        if (! $ok) {
            throw new RuntimeException('Login SSH gagal: username atau password salah, atau akun tidak boleh masuk dari IP ini.');
        }
    }

    /** @return array<string, string> isi /dude print, mis. enabled, data-directory, status */
    public function info(): array
    {
        $info = self::uraikan((string) $this->ssh->exec('/dude print'));
        $this->folder = trim($info['data-directory'] ?? 'dude', '/');

        return $info;
    }

    /** @return array<string, string> */
    public static function uraikan(string $teks): array
    {
        preg_match_all('/^\s*([a-z][a-z-]*):[ \t]*(.*?)\s*$/m', $teks, $m);

        return array_combine($m[1], $m[2]);
    }

    /** Kapan dude.db terakhir ditulis; berubah tiap ±20 detik. */
    public function waktuUbah(): int
    {
        $s = $this->ssh->stat($this->folder.'/dude.db');
        if (! isset($s['mtime'])) {
            throw new RuntimeException("File {$this->folder}/dude.db tidak terbaca. Periksa izin ftp akunnya.");
        }

        return $s['mtime'];
    }

    public function basisdata(): Basisdata
    {
        return new Basisdata($this->halaman(...));
    }

    /** Log The Dude yang ada di RouterOS (menu Logs > Action). @return list<array{string, string}> [waktu, isi] */
    public function log(): array
    {
        return self::uraikanLog((string) $this->ssh->exec('/log print without-paging where topics~"dude"'));
    }

    /** @return list<array{string, string}> */
    public static function uraikanLog(string $teks): array
    {
        preg_match_all('/^\s*(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d) (dude\S*) (.*?)\s*$/m', $teks, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => [$x[1], $x[3]], $m);
    }

    /** Isi file kecil di folder The Dude, mis. files/images/router.svg. */
    public function berkas(string $nama): ?string
    {
        $isi = $this->ssh->get($this->folder.'/'.$nama);

        return is_string($isi) ? $isi : null;
    }

    /**
     * Banyak halaman lewat satu file terbuka dan permintaan beruntun: 1.200 halaman ±2 detik.
     * phpseclib hanya menyediakan get(), yang membuka file untuk tiap potongan, jadi paket SFTP-nya dikirim langsung.
     *
     * @param  list<int>  $nomor
     * @return array<int, string>
     */
    private function halaman(array $nomor, int $ukuran): array
    {
        $baca = Closure::bind(function (string $file) use ($nomor, $ukuran): array {
            /** @var SFTP $this */
            $this->send_sftp_packet(NET_SFTP_OPEN, Strings::packSSH2('s', $this->realpath($file)).pack('N2', NET_SFTP_OPEN_READ, 0));
            $jawab = $this->get_sftp_packet();
            if ($this->packet_type !== NET_SFTP_HANDLE) {
                throw new RuntimeException("File {$file} tidak bisa dibuka.");
            }
            $pegangan = substr($jawab, 4);
            $hasil = [];
            foreach (array_chunk($nomor, Server::ANTREAN) as $grup) {
                foreach ($grup as $i => $n) {
                    $o = ($n - 1) * $ukuran;
                    $this->send_sftp_packet(NET_SFTP_READ, Strings::packSSH2('sN3', $pegangan, $o >> 32, $o & 0xFFFFFFFF, $ukuran), $i);
                }
                foreach ($grup as $i => $n) {
                    $jawab = $this->get_sftp_packet($i);
                    if ($this->packet_type === NET_SFTP_DATA) {
                        $hasil[$n] = substr($jawab, 4);
                    }
                }
            }
            $this->close_handle($pegangan);

            return $hasil;
        }, $this->ssh, SFTP::class);

        return $baca($this->folder.'/dude.db');
    }
}
