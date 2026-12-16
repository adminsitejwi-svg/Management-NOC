<?php

namespace App\Services\Pemantauan;

use phpseclib3\Net\SSH2;
use RuntimeException;
use Throwable;

/**
 * Layar perintah OLT lewat SSH. Semua perintah berjalan dalam satu sesi dan dianggap selesai begitu
 * prompt OLT (mis. "olt01#") muncul lagi, jadi membaca ratusan ONU tetap cepat.
 */
class OltSsh
{
    private const BATAS_BYTE = 262144;

    private const LANJUT = '-{2,}\s*\(?more\b[^\n]*|press any key[^\n]*|<---\s*more[^\n]*';

    private ?SSH2 $ssh = null;

    private bool $siap = false;

    private ?string $prompt = null;

    public function __construct(private string $host, private int $port, private string $user, private string $sandi) {}

    /** Sidik kunci server. Dibaca sebelum login, jadi password belum terkirim. */
    public function sidik(): string
    {
        $this->ssh = new SSH2($this->host, $this->port, 10);
        $this->siap = false;
        $this->prompt = null;
        $this->ssh->setTimeout(15);
        try {
            $kunci = explode(' ', (string) $this->ssh->getServerPublicHostKey());
        } catch (Throwable $e) {
            throw new RuntimeException(__('Tidak dapat terhubung ke :alamat (:pesan).', ['alamat' => "{$this->host}:{$this->port}", 'pesan' => self::rapikan($e->getMessage())]));
        }
        if (count($kunci) < 2) {
            throw new RuntimeException(__('Kunci server SSH tidak terbaca.'));
        }

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($kunci[1]), true)), '=');
    }

    /** $sidik = kunci server yang disetujui saat akun disimpan. */
    public function login(string $sidik): void
    {
        if (! hash_equals($sidik, $this->sidik())) {
            throw new RuntimeException(__('Kunci server SSH berubah, jadi password tidak dikirim. Kalau OLT memang diganti atau di-reset, simpan ulang akun SSH-nya.'));
        }
        try {
            $ok = $this->ssh->login($this->user, $this->sandi);
        } catch (Throwable $e) {
            throw new RuntimeException(__('Login SSH gagal (:pesan).', ['pesan' => self::rapikan($e->getMessage())]));
        }
        if (! $ok) {
            throw new RuntimeException(__('Login SSH gagal: username atau password salah.'));
        }
    }

    /**
     * @param  list<string>  $perintah
     * @return array<int, string> urutannya sama; perintah yang tidak sempat dijalankan tidak ada di hasil
     */
    public function jalankan(array $perintah, float $batasDetik): array
    {
        $batas = microtime(true) + $batasDetik;
        if (! $this->siap) {
            $this->ssh->setWindowSize(200, 500);
            $baris = explode("\n", rtrim(self::rapikan($this->baca(null, 2.0, $batas))));
            $akhir = trim((string) end($baris));
            $this->prompt = preg_match('/^[\w.\-()\/:@]{1,64}[#>]$/', $akhir) ? $akhir : null;
            $this->ssh->write("terminal length 0\r");
            $this->baca($this->prompt, 1.0, $batas);
            $this->siap = true;
        }

        $hasil = [];
        foreach ($perintah as $i => $p) {
            if (microtime(true) > $batas) {
                break;
            }
            $this->ssh->write($p."\r");
            $hasil[$i] = rtrim(self::rapikan($this->baca($this->prompt, 1.5, $batas)));
            if ($this->prompt !== null && ! str_ends_with($hasil[$i], $this->prompt)) {
                $this->prompt = null; // prompt berubah: berikutnya menunggu layar diam
            }
        }

        return $hasil;
    }

    public function tutup(): void
    {
        try {
            $this->ssh?->disconnect();
        } catch (Throwable) {
            // sudah terputus
        }
        $this->ssh = null;
        $this->siap = false;
    }

    /** Baca layar sampai $prompt muncul; kalau prompt tidak dikenal, sampai layar diam $diam detik. */
    private function baca(?string $prompt, float $diam, float $batas): string
    {
        $pola = $prompt === null ? null : '/('.preg_quote($prompt, '/').'\s*$|(?:'.self::LANJUT.')$)/i';
        $hasil = '';
        while (microtime(true) < $batas && strlen($hasil) < self::BATAS_BYTE) {
            $this->ssh->setTimeout($pola === null ? $diam : max(1.0, min(10.0, $batas - microtime(true))));
            $data = $pola === null ? $this->ssh->read() : $this->ssh->read($pola, SSH2::READ_REGEX);
            $hasil .= is_string($data) ? $data : '';
            $ekor = rtrim(self::rapikan(substr($hasil, -300)));
            if (preg_match('/('.self::LANJUT.')$/i', $ekor)) {
                $this->ssh->write(' ');

                continue;
            }
            if (($prompt !== null && str_ends_with($ekor, $prompt)) || ! is_string($data) || $data === '' || $this->ssh->isTimeout()) {
                break;
            }
        }

        return $hasil;
    }

    /** UTF-8 tanpa kode warna terminal, baris yang ditimpa, dan backspace. */
    private static function rapikan(string $teks): string
    {
        if (! mb_check_encoding($teks, 'UTF-8')) {
            $teks = mb_convert_encoding($teks, 'UTF-8', 'Windows-1252');
        }
        $teks = preg_replace('/\x1b(?:\[[0-?]*[ -\/]*[@-~]|\][^\x07\x1b]*(?:\x07|\x1b\\\\)|[()][0-9A-B]|[=>78DEHMZc])/', '', $teks) ?? $teks;
        $teks = preg_replace('/\r+\n/', "\n", $teks) ?? $teks;
        $teks = preg_replace('/[^\n]*\r(?!\n)(?=[^\n])/', '', $teks) ?? $teks;
        while (preg_match('/[^\n\x08]\x08/', $teks)) {
            $teks = preg_replace('/[^\n\x08]\x08/', '', $teks);
        }

        return preg_replace('/[\x00-\x08\x0b-\x1f\x7f]/', '', $teks) ?? $teks;
    }
}
