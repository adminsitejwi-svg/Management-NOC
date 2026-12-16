<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\KirimKodeVerifikasi;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Kode 6 angka untuk verifikasi email. Yang disimpan hanya hash-nya, di cache. */
class KodeVerifikasi
{
    /** Waktu yang dilihat pengguna, dalam detik. */
    public const MASA_BERLAKU = 120;

    /** Kelonggaran untuk waktu muat halaman dan pengiriman form. */
    private const KELONGGARAN = 15;

    /** Kode yang sama tidak bisa terus diperpanjang dengan keluar-masuk halaman. */
    private const UMUR_MAKSIMAL = 600;

    private const MAKS_SALAH = 5;

    private const MAKS_KIRIM = 5;

    private const JENDELA_KIRIM = 600;

    /**
     * Pengguna membuka halaman: waktu kembali penuh. Kode yang masih berlaku dipakai lagi,
     * supaya email yang sudah diterima tetap bisa dipakai; selain itu dikirim kode baru.
     *
     * @return bool false bila batas pengiriman tercapai
     */
    public function mulaiUlang(User $user): bool
    {
        $data = $this->data($user);

        if ($data && $this->sisaPercobaan($user) > 0 && now()->timestamp - $data['dibuat'] < self::UMUR_MAKSIMAL) {
            $this->simpan($user, ['berakhir' => now()->timestamp + self::MASA_BERLAKU] + $data);

            return true;
        }

        return $this->kirimBaru($user);
    }

    /** @return bool false bila batas pengiriman tercapai */
    public function kirimBaru(User $user): bool
    {
        if (RateLimiter::tooManyAttempts($this->kunciKirim($user), self::MAKS_KIRIM)) {
            return false;
        }
        RateLimiter::hit($this->kunciKirim($user), self::JENDELA_KIRIM);

        $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::forget($this->kunci($user));
        $user->notify(new KirimKodeVerifikasi($kode));

        // Disimpan setelah email diterima server, supaya lama pengiriman tidak memotong 2 menitnya.
        RateLimiter::clear($this->kunciSalah($user));
        $this->simpan($user, [
            'hash' => Hash::make($kode),
            'dibuat' => now()->timestamp,
            'berakhir' => now()->timestamp + self::MASA_BERLAKU,
        ]);

        return true;
    }

    public function cocok(User $user, string $kode): bool
    {
        $data = $this->data($user);

        if (! $data || $this->sisaPercobaan($user) < 1) {
            return false;
        }

        // Dihitung sebelum dicocokkan supaya banyak permintaan bersamaan tetap terbatas.
        if (RateLimiter::hit($this->kunciSalah($user), self::UMUR_MAKSIMAL * 2) > self::MAKS_SALAH
            || ! Hash::check($kode, $data['hash'])) {
            return false;
        }

        Cache::forget($this->kunci($user));

        return true;
    }

    /** Sisa detik yang ditampilkan; 0 berarti kode tidak bisa dipakai lagi. */
    public function sisaDetik(User $user): int
    {
        $data = $this->data($user);

        return $data && $this->sisaPercobaan($user) > 0 ? max(0, $data['berakhir'] - now()->timestamp) : 0;
    }

    public function sisaPercobaan(User $user): int
    {
        return RateLimiter::remaining($this->kunciSalah($user), self::MAKS_SALAH);
    }

    public function menitTunggu(User $user): int
    {
        return (int) ceil(RateLimiter::availableIn($this->kunciKirim($user)) / 60);
    }

    /** @return array{hash: string, dibuat: int, berakhir: int}|null */
    private function data(User $user): ?array
    {
        $data = Cache::get($this->kunci($user));

        return $data && now()->timestamp <= $data['berakhir'] + self::KELONGGARAN ? $data : null;
    }

    /** @param array{hash: string, dibuat: int, berakhir: int} $data */
    private function simpan(User $user, array $data): void
    {
        Cache::put($this->kunci($user), $data, self::MASA_BERLAKU + self::KELONGGARAN);
    }

    // Email ikut dalam kunci, jadi kode lama tidak berlaku bila alamatnya berubah.
    private function kunci(User $user): string
    {
        return "verifikasi:{$user->id}:".sha1($user->email);
    }

    private function kunciSalah(User $user): string
    {
        return $this->kunci($user).':salah';
    }

    private function kunciKirim(User $user): string
    {
        return $this->kunci($user).':kirim';
    }
}
