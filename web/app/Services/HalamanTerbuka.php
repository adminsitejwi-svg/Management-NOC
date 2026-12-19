<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Daftar halaman yang sedang terbuka di satu sesi login. Saat pindah halaman, halaman baru selalu tercatat sebelum yang lama melapor
 * ditutup, jadi daftar kosong berarti tab terakhirnya benar-benar sudah ditutup.
 */
class HalamanTerbuka
{
    /** Pengganti id untuk halaman error, yang tidak memuat js/halaman-terbuka.js. */
    private const GALAT = 'galat';

    /** Halaman yang dibuka lagi lewat tombol Kembali masih diterima selama ini (detik). */
    private const KEMBALI = 60;

    public function __construct(private Session $sesi) {}

    /** @return array{id: string, baru: bool} baru = halaman pertama setelah login */
    public function catat(): array
    {
        $id = Str::random(12);
        $baru = $this->isi() === null;
        // Permintaan berkala dan halaman yang dimuat lebih dulu oleh browser tidak terlihat pengguna.
        if (! request()->expectsJson() && ! str_contains((string) request()->header('Sec-Purpose'), 'prefetch')) {
            $this->ubah(fn (array $d) => [...array_diff($d, [self::GALAT]), $id]);
        }

        return ['id' => $id, 'baru' => $baru];
    }

    public function catatGalat(): void
    {
        if ($this->isi() !== null) {
            $this->ubah(fn (array $d) => [...array_diff($d, [self::GALAT]), self::GALAT]);
        }
    }

    /** Halaman lama tampil lagi (tombol Kembali). false = sudah terlalu lama ditinggal. */
    public function buka(string $id): bool
    {
        if ($this->semuaDitutup() && now()->timestamp - $this->isi()['tutup'] > self::KEMBALI) {
            return false;
        }
        $this->ubah(fn (array $d) => [...array_diff($d, [$id]), $id]);

        return true;
    }

    /** null = semua halaman. */
    public function tutup(?string $id): void
    {
        $this->ubah(fn (array $d) => $id === null ? [] : array_diff($d, [$id]));
    }

    public function semuaDitutup(): bool
    {
        return ($this->isi()['id'] ?? null) === [];
    }

    /** Sesi ini belum pernah membuka halaman. */
    public function belumAda(): bool
    {
        return $this->isi() === null;
    }

    private function kunci(): string
    {
        // Disimpan di cache, karena permintaan berkala yang lama menulis kembali isi sesi yang dibacanya di awal.
        if (! $this->sesi->has('halaman')) {
            $this->sesi->put('halaman', Str::random(40));
        }

        return 'halaman:'.$this->sesi->get('halaman');
    }

    private function isi(): ?array
    {
        return Cache::get($this->kunci());
    }

    private function ubah(callable $ganti): void
    {
        Cache::lock($this->kunci().':ubah', 5)->block(3, fn () => Cache::put($this->kunci(),
            ['id' => array_slice(array_values($ganti($this->isi()['id'] ?? [])), -50), 'tutup' => now()->timestamp], now()->addWeek()));
    }
}
