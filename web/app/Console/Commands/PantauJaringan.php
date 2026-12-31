<?php

namespace App\Console\Commands;

use App\Services\Cadangan;
use App\Services\Pemantauan\Olt;
use App\Services\Pemantauan\Perangkat;
use App\Services\Sinkron;
use App\Services\Wiki\WikiSinkron;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Dijalankan jalankan.bat & bagikan-internet.bat. Cukup satu jendela; yang kedua berhenti sendiri. */
class PantauJaringan extends Command
{
    protected $signature = 'pantau:jaringan {--sekali : Polling yang sudah waktunya, lalu selesai}';

    protected $description = 'Polling SNMP semua device di halaman Network Monitoring';

    public function handle(): int
    {
        if (! Perangkat::ambilGiliran()) {
            $this->info('Polling sudah berjalan di proses lain.');

            return self::SUCCESS;
        }
        if ($this->option('sekali')) {
            Perangkat::pollJatuhTempo();
            Perangkat::lepasGiliran();

            return self::SUCCESS;
        }

        $this->info('Pemantauan SNMP berjalan. Biarkan jendela ini terbuka.');
        $berikutnya = 0;
        while (true) {
            try {
                // Koneksi MySQL sempat putus: ambil lagi kuncinya. Kalau sedang dipakai polling dari halaman, tunggu sampai selesai.
                if (! Perangkat::punyaGiliran() && ! Perangkat::ambilGiliran()) {
                    sleep(2);

                    continue;
                }
                if ($n = Perangkat::pollJatuhTempo()) {
                    $this->line(now('Asia/Jakarta')->format('H:i:s')." {$n} device dibaca");
                }
                if (time() >= $berikutnya) {
                    $berikutnya = time() + 10;
                    Olt::bangunkan(); // NetMon ZTE, di proses terpisah
                    Sinkron::bangunkan(); // data dari dev.jwi.id, di proses terpisah juga
                    Sinkron::bangunkanGdoc();
                    Cadangan::bangunkan(); // cadangan harian ke drive lain
                    WikiSinkron::bangunkan(); // Wiki JWI dari wiki.jwi.id
                }
                sleep(2);
            } catch (Throwable $e) {
                // Misalnya MySQL sempat mati: tunggu lalu sambung lagi; kuncinya diambil di awal putaran.
                Log::error('Pemantauan SNMP: '.$e->getMessage());
                $this->error($e->getMessage());
                sleep(10);
                try {
                    DB::reconnect();
                } catch (Throwable) {
                    // MySQL belum menyala; dicoba lagi di putaran berikutnya.
                }
            }
        }
    }
}
