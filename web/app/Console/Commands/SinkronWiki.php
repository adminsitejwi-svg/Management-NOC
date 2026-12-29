<?php

namespace App\Console\Commands;

use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiSinkron;
use Illuminate\Console\Command;
use Throwable;

/** Dijalankan otomatis oleh pantau:jaringan. Di server tanpa itu, pasang lewat cron tiap 10 menit. */
class SinkronWiki extends Command
{
    protected $signature = 'wiki:sinkron';

    protected $description = 'Ambil isi baru atau berubah dari wiki.jwi.id ke Wiki JWI';

    public function handle(): int
    {
        date_default_timezone_set('Asia/Jakarta');
        set_time_limit(0);
        try {
            $h = (new WikiSinkron(new WikiData(0, true), fn (string $s) => $this->line($s)))->jalankan();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        array_map($this->warn(...), $h['peringatan']);
        $this->info("Selesai: {$h['baru']} baru, {$h['ubah']} diperbarui, {$h['hapus']} dihapus, {$h['bentrok']} bentrok.");

        return self::SUCCESS;
    }
}
