<?php

namespace App\Console\Commands;

use App\Services\Sinkron;
use Illuminate\Console\Command;

/** Dijalankan otomatis oleh pantau:jaringan dan halaman yang dibuka; tidak perlu dijadwalkan sendiri. */
class SinkronPortal extends Command
{
    protected $signature = 'sinkron:portal {--paksa : Jalankan sekarang walau belum waktunya}';

    protected $description = 'Ambil Data Rak DC, Interkoneksi, dan Topologi dari dev.jwi.id';

    public function handle(Sinkron $sinkron): int
    {
        if (! config('sinkron.aktif')) {
            $this->info('Sinkron dimatikan (SINKRON_AKTIF=false di web/.env).');

            return self::SUCCESS;
        }
        if (! Sinkron::diatur()) {
            $this->error('Isi SINKRON_URL dan SINKRON_KUNCI (minimal 32 karakter) di web/.env dulu.');

            return self::FAILURE;
        }
        if (! $this->option('paksa') && ! Sinkron::jatuhTempo()) {
            return self::SUCCESS;
        }
        if (! Sinkron::ambilGiliran()) {
            $this->info('Sinkron sudah berjalan di proses lain.');

            return self::SUCCESS;
        }
        try {
            return $sinkron->jalankan(fn (string $s) => $this->line($s)) ? self::SUCCESS : self::FAILURE;
        } finally {
            Sinkron::lepasGiliran();
        }
    }
}
