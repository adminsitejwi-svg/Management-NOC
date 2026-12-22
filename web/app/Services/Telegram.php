<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Bot Telegram. Token tidak pernah ikut di pesan galat, karena token itu bagian dari alamatnya. */
class Telegram
{
    public static function aktif(): bool
    {
        return self::lengkap() && config('telegram.kirim', true);
    }

    public static function lengkap(): bool
    {
        return (string) config('telegram.token') !== '' && self::tujuan() !== [];
    }

    /** @return list<string> akun dan grup di TELEGRAM_CHAT, dipisah koma */
    public static function tujuan(): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', (string) config('telegram.chat'))), fn ($c) => $c !== '')));
    }

    /**
     * @param  string  $isi  teks HTML; nama dari luar harus lewat e() dulu
     * @return list<string> tujuan yang gagal sementara, perlu dikirim ulang
     *
     * @throws RuntimeException kalau tidak satu pun tujuan menerimanya
     */
    public static function kirim(string $isi, ?array $tujuan = null): array
    {
        $tujuan ??= self::tujuan();
        $ulang = $galat = [];
        foreach ($tujuan as $chat) {
            try {
                self::kirimKe($chat, $isi);
            } catch (Throwable $e) {
                $galat[] = $e->getMessage();
                // 4xx = ditolak tetap, mis. bot dikeluarkan dari grup; dikirim ulang pun percuma.
                if ($e->getCode() < 400 || $e->getCode() >= 500 || $e->getCode() === 429) {
                    $ulang[] = $chat;
                } else {
                    Log::warning("Telegram tujuan {$chat}: ".$e->getMessage());
                }
            }
        }
        if ($galat && count($galat) === count($tujuan)) {
            throw new RuntimeException($galat[0]);
        }

        return $ulang;
    }

    public static function panggil(string $metode, array $data = []): mixed
    {
        $r = self::minta($metode, $data);
        if ($r->json('ok') !== true) {
            throw new RuntimeException('Telegram menolak: '.($r->json('description') ?? 'HTTP '.$r->status()), $r->status());
        }

        return $r->json('result');
    }

    private static function kirimKe(string $chat, string $isi): void
    {
        $data = ['chat_id' => $chat, 'text' => $isi, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
        // Grup yang diubah menjadi supergroup mendapat ID baru; Telegram menyebutkannya di jawaban.
        if ($pindah = self::minta('sendMessage', $data, $r)->json('parameters.migrate_to_chat_id')) {
            Log::warning("Telegram: ID grup {$chat} berubah, ganti di TELEGRAM_CHAT menjadi {$pindah}.");
            self::panggil('sendMessage', ['chat_id' => $pindah] + $data);
        } elseif ($r->json('ok') !== true) {
            throw new RuntimeException('Telegram menolak: '.($r->json('description') ?? 'HTTP '.$r->status()), $r->status());
        }
    }

    private static function minta(string $metode, array $data, ?Response &$r = null): Response
    {
        try {
            return $r = Http::connectTimeout(10)->timeout(20)->withoutRedirecting()
                ->post('https://api.telegram.org/bot'.config('telegram.token').'/'.$metode, $data);
        } catch (Throwable) {
            throw new RuntimeException('Telegram tidak bisa dihubungi.');
        }
    }
}
