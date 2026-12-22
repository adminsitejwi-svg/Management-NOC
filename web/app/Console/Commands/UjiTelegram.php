<?php

namespace App\Console\Commands;

use App\Services\Dude\Simpanan;
use App\Services\Pemantauan\Waktu;
use App\Services\Telegram;
use Illuminate\Console\Command;
use Throwable;

class UjiTelegram extends Command
{
    protected $signature = 'telegram:uji';

    protected $description = 'Tampilkan ID grup yang memuat bot, atau kirim pesan percobaan ke tiap tujuan TELEGRAM_CHAT dan tampilkan hasilnya satu per satu';

    public function handle(): int
    {
        if (config('telegram.token') === '') {
            $this->error('Isi TELEGRAM_TOKEN di web/.env dulu.');

            return self::FAILURE;
        }
        try {
            $this->line('Bot: @'.Telegram::panggil('getMe')['username']);
            if (Telegram::lengkap()) {
                return $this->uji();
            }
            $chat = [];
            foreach (Telegram::panggil('getUpdates') as $u) {
                $c = $u['message']['chat'] ?? $u['my_chat_member']['chat'] ?? $u['channel_post']['chat'] ?? null;
                if ($c) {
                    $chat[$c['id']] = $c['title'] ?? $c['first_name'] ?? '';
                }
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($chat as $id => $nama) {
            $this->line("  TELEGRAM_CHAT={$id}   ({$nama})");
        }
        $this->warn($chat ? 'Salin salah satu baris di atas ke web/.env.' : 'Belum ada grup. Masukkan bot ke grup, kirim /start di grup itu, lalu jalankan lagi.');

        return self::FAILURE;
    }

    /** Tiap tujuan dikirimi sendiri-sendiri, supaya terlihat mana yang gagal dan kenapa. */
    private function uji(): int
    {
        $semuaOk = true;
        foreach (Telegram::tujuan() as $chat) {
            try {
                $info = Telegram::panggil('getChat', ['chat_id' => $chat]);
                Telegram::kirim('✅ Percobaan notifikasi Management NOC berhasil.', [$chat]);
                $this->info("  OK     {$chat} ({$info['type']} \"".($info['title'] ?? $info['first_name'] ?? '').'")');
            } catch (Throwable $e) {
                $semuaOk = false;
                $this->error("  GAGAL  {$chat}: ".$e->getMessage());
            }
        }

        $this->line('');
        $this->line('Mengirim notifikasi otomatis (TELEGRAM_KIRIM): '.(config('telegram.kirim', true) ? 'ya' : 'TIDAK, komputer ini tidak mengirim'));
        $tunda = intdiv((int) config('telegram.tunda', 0), 60);
        $this->line('Kabar DOWN pertama (TELEGRAM_TUNDA_MENIT): '.($tunda > 0 ? "setelah down {$tunda} menit" : 'langsung'));
        $ingat = intdiv((int) config('telegram.ingat', 0), 60);
        $this->line('Kabar ulang "MASIH DOWN" (TELEGRAM_INGAT_MENIT): '.($ingat > 0 ? "tiap {$ingat} menit" : 'mati'));
        $info = Simpanan::data('info.json');
        if (! isset($info['dibaca'])) {
            $semuaOk = false;
            $this->warn('Data The Dude belum pernah terbaca di komputer ini: cek cron dan akses ke server The Dude (port TCP 9922).');
        } else {
            $lalu = time() - (int) $info['dibaca'];
            $this->line('Data The Dude terakhir terbaca: '.Waktu::format('d/m/Y H:i:s', (int) $info['dibaca']).' WIB ('.intdiv($lalu, 60).' menit lalu)');
            if ($lalu > 300) {
                $semuaOk = false;
                $this->warn('Lebih dari 5 menit: dude:pantau tidak berjalan atau server The Dude tidak terjangkau, jadi notifikasi tidak terkirim.');
            }
            if ($info['galat'] ?? null) {
                $this->warn('Galat terakhir saat membaca The Dude: '.$info['galat']);
            }
        }

        return $semuaOk ? self::SUCCESS : self::FAILURE;
    }
}
