<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Menyiapkan config/menu.php untuk sidebar, halaman "Coming soon", dan hak akses. */
class MenuSamping
{
    /** @return array<string, list<array<string, mixed>>> */
    public function bagian(): array
    {
        return collect(config('menu'))->map(fn (array $menu) => array_map($this->lengkapi(...), $menu))->all();
    }

    /** Semua menu yang bisa dibuka, tanpa kelompok induknya. */
    public function semua(): Collection
    {
        return collect($this->bagian())->flatten(1)
            ->flatMap(fn (array $m) => $m['anak'] ?? [$m])
            ->values();
    }

    /** Isi sidebar untuk satu akun: hanya halaman yang boleh dibukanya. */
    public function untuk(User $user): array
    {
        $boleh = fn (array $m) => $user->bisaMembuka($m);

        return collect($this->bagian())->map(fn (array $daftar) => collect($daftar)
            ->map(fn (array $m) => isset($m['anak']) ? ['anak' => array_values(array_filter($m['anak'], $boleh))] + $m : $m)
            ->filter(fn (array $m) => isset($m['anak']) ? $m['anak'] !== [] : $boleh($m))
            ->values()->all()
        )->filter()->all();
    }

    /** Halaman yang bisa diatur di Hak Akses: [bagian => [slug => nama]]. */
    public function pilihan(): array
    {
        return collect($this->bagian())->map(fn (array $daftar) => collect($daftar)
            ->flatMap(fn (array $m) => $m['anak'] ?? [$m])
            ->reject(fn (array $m) => $m['admin'] ?? false)
            ->groupBy('slug') // slug yang sama = satu centang untuk beberapa halaman
            ->map(fn ($m) => (isset($m[0]['induk']) ? __($m[0]['induk']).' - ' : '').$m->map(fn (array $h) => __($h['nama']))->join(', '))
            ->all()
        )->filter()->all();
    }

    /** @return list<string> */
    public function kunci(): array
    {
        return array_merge(...array_map(array_keys(...), array_values($this->pilihan())));
    }

    private function lengkapi(array $menu): array
    {
        if (isset($menu['anak'])) {
            $warisan = ['induk' => $menu['nama'], 'ikon' => $menu['ikon']];

            return ['anak' => array_map(fn ($m) => $this->lengkapi($m + $warisan), $menu['anak'])] + $menu;
        }

        $slug = $menu['slug'] ?? Str::slug($menu['nama']);

        return $menu + [
            'slug' => $slug,
            'url' => isset($menu['route']) ? route($menu['route']) : route('segera-hadir', $slug),
            'aktif' => isset($menu['route']) ? request()->routeIs($menu['route'], $menu['route'].'.*') && ! request()->routeIs($menu['kecuali'] ?? []) : request()->is("menu/{$slug}"),
        ];
    }
}
