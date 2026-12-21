<?php

namespace App\Services\Dude;

use Illuminate\Support\Facades\File;
use PDO;
use phpseclib3\Net\SFTP;
use RuntimeException;
use Throwable;

/** Server The Dude lewat SSH. Tidak pernah mengubah apa pun di MikroTik. */
class Server
{
    private const KEPALA = "SQLite format 3\0";

    private ?SFTP $ssh = null;

    /** @param array{host: string, port: int, user: string, sandi: string, sidik: string} $atur */
    public function __construct(private array $atur) {}

    /** Dibaca sebelum login, jadi password belum terkirim. */
    public function sidik(): string
    {
        $this->ssh = new SFTP($this->atur['host'], $this->atur['port'], 10);
        $this->ssh->setTimeout(30);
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
        return self::uraikan((string) $this->ssh->exec('/dude print'));
    }

    /** @return array<string, string> */
    public static function uraikan(string $teks): array
    {
        preg_match_all('/^\s*([a-z][a-z-]*):[ \t]*(.*?)\s*$/m', $teks, $m);

        return array_combine($m[1], $m[2]);
    }

    /** Salinan lama baru diganti setelah yang baru lengkap dan memang database SQLite. */
    public function salin(string $folder, string $tujuan): int
    {
        File::ensureDirectoryExists(dirname($tujuan));
        $asal = trim($folder, '/').'/dude.db';
        $baru = $tujuan.'.baru';
        try {
            if (! $this->ssh->get($asal, $baru)) {
                throw new RuntimeException("File {$asal} tidak bisa disalin. Periksa izin ftp akunnya dan folder data The Dude.");
            }
            if (file_get_contents($baru, false, null, 0, 16) !== self::KEPALA) {
                throw new RuntimeException("File {$asal} bukan database SQLite.");
            }
            File::move($baru, $tujuan);
        } finally {
            File::delete($baru);
        }

        return (int) filesize($tujuan);
    }

    /** @return array<string, array{kolom: list<string>, baris: int}> hanya susunannya, bukan isinya */
    public static function tabel(string $file): array
    {
        $db = new PDO('sqlite:'.$file, options: [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
        $hasil = [];
        foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $nama) {
            $kutip = '"'.str_replace('"', '""', $nama).'"';
            $hasil[$nama] = [
                'kolom' => $db->query("PRAGMA table_info({$kutip})")->fetchAll(PDO::FETCH_COLUMN, 1),
                'baris' => (int) $db->query("SELECT COUNT(*) FROM {$kutip}")->fetchColumn(),
            ];
        }

        return $hasil;
    }
}
