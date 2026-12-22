<?php

namespace App\Console\Commands;

use App\Services\Dude\Server;
use Illuminate\Console\Command;
use Throwable;

class UjiDude extends Command
{
    protected $signature = 'dude:uji';

    protected $description = 'Uji sambungan SSH ke server The Dude (hanya membaca)';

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
            foreach ($server->info() as $nama => $isi) {
                $this->line("  {$nama}: {$isi}");
            }
            $this->line('  dude.db terakhir ditulis '.(time() - $server->waktuUbah()).' detik lalu');
            $server->basisdata();
            $this->info('dude.db dapat dibaca.');
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
