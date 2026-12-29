<?php

namespace App\Console\Commands;

use App\Services\Pemantauan\Olt;
use Illuminate\Console\Command;

/** Dijalankan otomatis tiap 5 menit oleh pantau:jaringan; tidak perlu dijadwalkan sendiri. */
class PantauZte extends Command
{
    protected $signature = 'pantau:zte {--paksa : Baca semua OLT sekarang walau belum waktunya}';

    protected $description = 'Baca ONU & redaman semua OLT ZTE di halaman NetMon ZTE lewat SSH';

    public function handle(): int
    {
        if (! config('pemantauan.zte')) {
            $this->info('NetMon ZTE sedang dinonaktifkan (NETMON_ZTE_AKTIF).');

            return self::SUCCESS;
        }
        if (! Olt::ambilGiliran()) {
            $this->info('Sinkron OLT sudah berjalan di proses lain.');

            return self::SUCCESS;
        }
        Olt::sinkron((bool) $this->option('paksa'), fn (string $s) => $this->line($s));
        Olt::lepasGiliran();

        return self::SUCCESS;
    }
}
