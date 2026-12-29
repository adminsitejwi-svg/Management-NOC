<?php

namespace App\Console\Commands;

use App\Services\Dude\Kabar;
use App\Services\Dude\Pantau;
use App\Services\Dude\Server;
use App\Services\Dude\Simpanan;
use App\Services\Telegram;
use Illuminate\Console\Command;
use Throwable;

/** Di Windows dijalankan halaman The Dude, di hosting oleh cron.sh: terus-menerus selama halamannya dibuka, selain itu sekali tiap 5 menit. Kalau notifikasi Telegram aktif, terus-menerus. */
class PantauDude extends Command
{
    /** Dari cron, prosesnya diganti yang baru tiap 30 menit, supaya kode dan pengaturan yang diperbarui ikut terpakai (detik). */
    private const UMUR = 1800;

    protected $signature = 'dude:pantau {--sekali : Baca satu kali lalu selesai}
        {--tunggu=0 : Untuk cron tiap menit: tunggu sekian detik sampai halamannya dibuka atau salinannya sudah 5 menit}';

    protected $description = 'Salin peta, status, dan gangguan dari server The Dude (hanya membaca)';

    public function handle(): int
    {
        if (! Server::diatur()) {
            $this->error('Isi DUDE_HOST, DUDE_USER, DUDE_PASSWORD, dan DUDE_SIDIK di web/.env dulu.');

            return self::FAILURE;
        }
        if (! Simpanan::ambilGiliran()) {
            $this->info('Sinkron The Dude sudah berjalan di proses lain.');

            return self::SUCCESS;
        }

        $batas = time() + (int) $this->option('tunggu');
        while ((int) $this->option('tunggu') > 0 && ! Simpanan::dilihat() && ! Simpanan::waktunya() && ! Telegram::aktif()) {
            if (time() >= $batas) {
                Simpanan::lepasGiliran();

                return self::SUCCESS;
            }
            sleep(2);
        }

        $sekali = (bool) $this->option('sekali');
        $selesai = (int) $this->option('tunggu') > 0 ? time() + self::UMUR : PHP_INT_MAX;
        $kabar = new Kabar;
        $pantau = null;
        do {
            $berhasil = true;
            Simpanan::tandaiDicoba();
            try {
                $pantau ??= $this->sambung();
                $mulai = microtime(true);
                $berubah = $pantau->putar();
                if ($berubah) {
                    $pantau->ambilIkon();
                    $this->line(sprintf('%s  tersalin dalam %.1f detik', date('H:i:s'), microtime(true) - $mulai));
                }
                $kabar->periksa($berubah);
            } catch (Throwable $e) {
                $berhasil = false;
                $pantau = null; // sambung ulang
                $this->error($e->getMessage());
                Simpanan::catat(['galat' => $e->getMessage()]);
                $kabar->putus();
            }
            if (! $sekali) {
                // Yang ditanya tiap detik hanya waktu tulis dude.db; isinya dibaca kalau berubah.
                sleep($berhasil ? 1 : 15);
            }
        } while (! $sekali && time() < $selesai && (Simpanan::dilihat() || Telegram::aktif()) && Simpanan::masihGiliran());
        Simpanan::lepasGiliran();

        return $berhasil ? self::SUCCESS : self::FAILURE;
    }

    private function sambung(): Pantau
    {
        $server = new Server(config('dude'));
        $server->login();
        $server->info();

        return new Pantau($server);
    }
}
