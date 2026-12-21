<?php

namespace App\Console\Commands;

use App\Services\Dude\Server;
use Illuminate\Console\Command;
use Throwable;

class UjiDude extends Command
{
    protected $signature = 'dude:uji';

    protected $description = 'Uji sambungan SSH ke server The Dude dan salin dude.db (hanya membaca)';

    public function handle(): int
    {
        $atur = config('dude');
        if ($atur['host'] === '' || $atur['user'] === '') {
            $this->error('Isi DUDE_HOST dan DUDE_USER di web/.env dulu.');

            return self::FAILURE;
        }
        $server = new Server($atur);
        try {
            if ($atur['sidik'] === '') {
                $this->line('Sidik kunci server: '.$server->sidik());
                $this->warn('Isikan ke DUDE_SIDIK di web/.env, lalu jalankan lagi. Password belum dikirim.');

                return self::FAILURE;
            }
            $server->login();
            $this->info('Login berhasil.');
            $info = $server->info();
            foreach ($info as $nama => $isi) {
                $this->line("  {$nama}: {$isi}");
            }
            $file = storage_path('app/private/dude/dude.db');
            $mulai = microtime(true);
            $byte = $server->salin($info['data-directory'] ?? 'dude', $file);
            $this->info(sprintf('dude.db tersalin: %.1f MB dalam %.1f detik.', $byte / 1048576, microtime(true) - $mulai));
            $this->table(['Tabel', 'Baris', 'Kolom'], collect(Server::tabel($file))->map(fn ($t, $n) => [$n, $t['baris'], implode(', ', $t['kolom'])])->values()->all());
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
