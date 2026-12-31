<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;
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
            ->flatMap($this->datar(...))
            ->values();
    }

    /**
     * Isi sidebar untuk satu akun: hanya halaman yang boleh dibukanya.
     *
     * @param  array<string, mixed>  $data  data halaman yang sedang dibuka, untuk menu yang memakai 'parameter'
     */
    public function untuk(User $user, array $data = []): array
    {
        return collect($this->bagian())->map(fn (array $daftar) => $this->saring($daftar, $user, $data))->filter()->all();
    }

    /** Halaman yang bisa diatur di Hak Akses: [bagian => [slug => nama]]. */
    public function pilihan(): array
    {
        return collect($this->bagian())->map(fn (array $daftar) => collect($daftar)
            ->flatMap($this->datar(...))
            ->reject(fn (array $m) => $m['admin'] ?? false)
            ->groupBy('slug') // slug yang sama = satu centang untuk beberapa halaman
            ->map(fn ($m) => (($m[0]['induk'] ?? $m[0]['nama']) !== $m[0]['nama'] ? __($m[0]['induk']).' - ' : '').$m->map(fn (array $h) => __($h['nama']))->join(', '))
            ->all()
        )->filter()->all();
    }

    /** @return list<string> */
    public function kunci(): array
    {
        return array_merge(...array_map(array_keys(...), array_values($this->pilihan())));
    }

    /** Membuang menu yang tidak boleh dibuka, termasuk kelompok yang jadi kosong, dan menandai yang menyala. */
    private function saring(array $daftar, User $user, array $data): array
    {
        return collect($daftar)->map(function (array $m) use ($user, $data) {
            if (isset($m['anak'])) {
                $anak = $this->saring($m['anak'], $user, $data);

                if ($anak !== [] && ($m['satu'] ?? false)) {
                    return ['url' => isset($m['kartu']) ? route($m['kartu']) : $anak[0]['url'], 'aktif' => collect($anak)->contains('aktif', true) || request()->routeIs($m['kartu'] ?? [])] + Arr::except($m, 'anak');
                }

                return $anak === [] ? null : ['anak' => $anak, 'buka' => collect($this->datar($m))->contains('aktif', true)] + $m;
            }
            $cocok = collect($m['parameter'] ?? [])->every(fn ($v, $k) => ($data[$k] ?? null) === $v);

            return $user->bisaMembuka($m) ? ['aktif' => $m['aktif'] && $cocok] + $m : null;
        })->filter()->values()->all();
    }

    /** @return list<array<string, mixed>> halaman di dalam satu menu, sampai tingkat terdalam */
    private function datar(array $menu): array
    {
        return isset($menu['anak']) ? array_merge(...array_map($this->datar(...), $menu['anak'])) : [$menu];
    }

    private function lengkapi(array $menu): array
    {
        if (isset($menu['anak'])) {
            $warisan = ['induk' => $menu['induk'] ?? $menu['nama'], 'ikon' => $menu['ikon'], 'kartu' => $menu['kartu'] ?? null];

            return ['anak' => array_map(fn ($m) => $this->lengkapi($m + $warisan), $menu['anak'])] + $menu;
        }

        $slug = $menu['slug'] ?? Str::slug($menu['nama']);

        return $menu + [
            'slug' => $slug,
            'url' => isset($menu['route']) ? route($menu['tujuan'] ?? $menu['route'], $menu['parameter'] ?? []) : route('segera-hadir', $slug),
            'aktif' => isset($menu['route']) ? request()->routeIs($menu['route'], $menu['route'].'.*') && ! request()->routeIs($menu['kecuali'] ?? []) : request()->is("menu/{$slug}"),
        ];
    }
}
