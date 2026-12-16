<?php

namespace App\Notifications;

use App\Services\KodeVerifikasi;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class KirimKodeVerifikasi extends Notification
{
    public function __construct(public readonly string $kode) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':kode adalah kode verifikasi Anda', ['kode' => $this->kode]))
            ->greeting(__('Halo :nama,', ['nama' => $notifiable->name]))
            ->line(__('Masukkan kode ini di halaman verifikasi untuk mulai memakai akun Anda:'))
            ->line(new HtmlString('<strong style="font-size: 30px; letter-spacing: 6px; color: #14213d;">'.$this->kode.'</strong>'))
            ->line(__('Kode berlaku :n menit. Jangan berikan kode ini kepada siapa pun.', ['n' => KodeVerifikasi::MASA_BERLAKU / 60]))
            ->line(__('Abaikan email ini kalau Anda tidak merasa mendaftar.'))
            ->salutation(config('app.name'));
    }
}
