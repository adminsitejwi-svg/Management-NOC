<?php

namespace App\Services\Dude;

use PDO;
use UnexpectedValueException;

/** Satu putaran baca dari server The Dude ke Simpanan. */
class Pantau
{
    /** Tabel gangguan dibaca utuh lagi tiap 15 menit (detik). */
    private const BACA_SEMUA = 900;

    /** @var array<int, string> isi mentah putaran sebelumnya, supaya hanya objek yang berubah yang diurai ulang */
    private array $mentah = [];

    /** @var array<int, array<int, mixed>> */
    private array $objek = [];

    private int $terakhir = 0;

    private int $bacaSemua = 0;

    public function __construct(private Server $server)
    {
        // Diingat antar proses: cron memulai proses baru tiap 5 menit.
        $this->bacaSemua = (int) (Simpanan::data('info.json')['gangguan_semua'] ?? 0);
    }

    /** @return bool false kalau databasenya belum berubah sejak putaran lalu */
    public function putar(): bool
    {
        $waktu = $this->server->waktuUbah();
        if ($waktu === $this->terakhir) {
            return false;
        }

        // Server bisa sedang menulis; halaman yang tercampur terdeteksi, lalu dibaca ulang.
        for ($i = 1; ; $i++) {
            try {
                $susunan = $this->baca($this->server->basisdata());
                break;
            } catch (UnexpectedValueException $e) {
                if ($i === 4) {
                    throw $e;
                }
                sleep(1);
            }
        }

        $lama = Simpanan::data('info.json');
        $versi = [
            'struktur' => $this->simpan('struktur', $susunan->struktur(), $lama),
            'status' => $this->simpan('status', $susunan->status(), $lama),
            'sumber' => $this->simpan('sumber', $susunan->sumberGrafik(), $lama),
            'log' => $this->simpan('log', $this->server->log(), $lama),
        ];
        // Terakhir, supaya versi baru baru terlihat setelah semua filenya lengkap.
        Simpanan::catat($versi + ['waktu' => $waktu, 'dibaca' => time(), 'galat' => null]);
        $this->terakhir = $waktu;

        return true;
    }

    /** Ikon asli The Dude, cukup sekali. */
    public function ambilIkon(): void
    {
        foreach (Simpanan::data('struktur.json')['berkas'] ?? [] as [$nama]) {
            if (preg_match('/^[\w .-]+\.(svg|png|gif|jpe?g)$/i', $nama) && Simpanan::isi('ikon-'.$nama) === null
                && ($isi = $this->server->berkas('files/images/'.$nama) ?? $this->server->berkas('files/default/images/'.$nama)) !== null) {
                Simpanan::tulis('ikon-'.$nama, $isi);
            }
        }
    }

    private function baca(Basisdata $db): Susunan
    {
        $mentah = $objek = [];
        foreach ($db->baris('objs') as [$id, $kolom]) {
            $mentah[$id] = $kolom[1];
            $objek[$id] = ($this->mentah[$id] ?? null) === $kolom[1] ? $this->objek[$id] : M2::urai($kolom[1]);
        }
        $this->mentah = $mentah;
        $this->objek = $objek;
        $susunan = new Susunan($objek);

        // Riwayat gangguan memakai SQLite; tanpa itu peta dan status tetap berjalan.
        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return $susunan;
        }
        $rentang = time() - $this->bacaSemua > self::BACA_SEMUA ? null : Simpanan::rentangGangguan($susunan->status());
        Simpanan::simpanGangguan($db->baris('outages', $rentang), $rentang === null);
        if ($rentang === null) {
            $this->bacaSemua = time();
            Simpanan::catat(['gangguan_semua' => $this->bacaSemua]);
        }

        return $susunan;
    }

    /** @param array<string, mixed> $lama */
    private function simpan(string $nama, array $data, array $lama): string
    {
        $isi = Simpanan::json($data);
        $versi = md5($isi);
        if (($lama[$nama] ?? null) !== $versi || ! is_file(Simpanan::folder($nama.'.json'))) {
            Simpanan::tulis($nama.'.json', $isi);
        }

        return $versi;
    }
}
