<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AturEmail extends Command
{
    protected $signature = 'email:atur';

    protected $description = 'Pasang App Password Gmail dan aktifkan pengiriman email sungguhan';

    public function handle(): int
    {
        $alamat = config('mail.mailers.smtp.username');
        $this->line("Pengirim: {$alamat}");
        $this->line('Buat App Password di https://myaccount.google.com/apppasswords lalu tempel di sini.');

        // Google menampilkannya dalam 4 kelompok berspasi.
        $sandi = preg_replace('/\s+/', '', (string) $this->secret('App Password (16 huruf, tidak terlihat saat diketik)'));

        if (! preg_match('/^[a-z]{16}$/i', $sandi)) {
            $this->error('App Password harus 16 huruf. Password akun Gmail biasa tidak bisa dipakai.');

            return self::FAILURE;
        }

        config(['mail.mailers.smtp.password' => $sandi]);

        try {
            Mail::mailer('smtp')->raw(
                'Pengiriman email dari '.config('app.name').' sudah aktif.',
                fn ($pesan) => $pesan->to($alamat)->subject('Tes email '.config('app.name')),
            );
        } catch (TransportExceptionInterface $e) {
            $this->error('Gagal, pengaturan tidak diubah. Jawaban server:');
            $this->line($e->getMessage());

            return self::FAILURE;
        }

        $this->simpan(['MAIL_MAILER' => 'smtp', 'MAIL_PASSWORD' => $sandi]);
        $this->info("Berhasil. Email tes dikirim ke {$alamat}, dan email verifikasi sekarang dikirim sungguhan.");

        return self::SUCCESS;
    }

    /** @param array<string, string> $nilai */
    private function simpan(array $nilai): void
    {
        $berkas = $this->laravel->environmentFilePath();
        $isi = file_get_contents($berkas);

        foreach ($nilai as $kunci => $baru) {
            $isi = preg_replace("/^{$kunci}=[^\r\n]*/m", "{$kunci}={$baru}", $isi);
        }

        file_put_contents($berkas, $isi);
    }
}
