<?php

namespace App\Console\Commands;

use App\Services\Cadangan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class BuatCadangan extends Command
{
    protected $signature = 'cadangan:buat';

    protected $description = 'Cadangkan database dan berkas unggahan ke CADANGAN_FOLDER';

    public function handle(Cadangan $cadangan): int
    {
        try {
            $h = $cadangan->buat();
        } catch (Throwable $e) {
            Log::critical('Cadangan gagal: '.$e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(sprintf('%s tersimpan (%.1f MB, %d berkas unggahan).', $h['file'], $h['ukuran'] / 1048576, $h['berkas']));
        foreach ($h['gagal'] as $g) {
            Log::error('Cadangan tidak tersimpan di '.$g);
            $this->warn('Tidak tersimpan di '.$g);
        }

        return self::SUCCESS;
    }
}
