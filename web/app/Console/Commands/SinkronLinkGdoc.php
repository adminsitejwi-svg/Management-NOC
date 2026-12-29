<?php

namespace App\Console\Commands;

use App\Services\Sinkron;
use Illuminate\Console\Command;

/** Dijalankan otomatis oleh pantau:jaringan dan halaman Link GDOC yang dibuka. */
class SinkronLinkGdoc extends Command
{
    protected $signature = 'sinkron:link-gdoc';

    protected $description = 'Ambil Link GDOC dari dev.jwi.id';

    public function handle(Sinkron $sinkron): int
    {
        if (! Sinkron::gdocDiatur()) {
            $this->error('Isi SINKRON_URL dan SINKRON_KUNCI (minimal 32 karakter) di web/.env, dan jangan isi SINKRON_LINK_GDOC=false.');

            return self::FAILURE;
        }
        $kunci = fopen(storage_path('framework/sinkron-link-gdoc.lock'), 'c');
        if (! $kunci || ! flock($kunci, LOCK_EX | LOCK_NB)) {
            $this->info('Sinkron sudah berjalan di proses lain.');

            return self::SUCCESS;
        }

        return $sinkron->linkGdoc(fn (string $s) => $this->line($s)) ? self::SUCCESS : self::FAILURE;
    }
}
