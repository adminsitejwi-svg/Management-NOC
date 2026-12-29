<?php

namespace App\Services\Dude;

/** Jumlah toko yang up dan yang down untuk dashboard. Toko = device di map pada config dude.peta_toko. */
class Toko
{
    /** Banyaknya toko terbaru yang ditulis per kartu. */
    private const TERBARU = 3;

    /**
     * Down kalau semua layanannya down, sama dengan halaman The Dude; yang membalas sebagian masih dihitung up.
     * Device yang dimatikan atau belum pernah diperiksa The Dude tidak dihitung.
     *
     * @return array{jumlah: int, up: int, down: int, peta: list<array{nama: string, jumlah: int, up: int, down: int}>, up_baru: list<array{nama: string, peta: string, sejak: int}>, down_baru: list<array{nama: string, peta: string, sejak: int}>}
     */
    public static function hitung(array $struktur, array $status): array
    {
        $layanan = $semua = $peta = [];
        foreach ($struktur['layanan'] ?? [] as $id => [$device, , $aktif]) {
            if ($aktif && ($status[$id][0] ?? 0) !== 0) {
                $layanan[$device][] = $status[$id];
            }
        }
        $dicari = array_map(self::rapi(...), config('dude.peta_toko'));
        foreach ($struktur['peta'] ?? [] as $p => $x) {
            if (! in_array(self::rapi($x['n'] ?? ''), $dicari, true)) {
                continue;
            }
            $baris = ['nama' => trim($x['n']), 'jumlah' => 0, 'up' => 0, 'down' => 0];
            $ada = [];
            foreach ($struktur['item'][$p] ?? [] as $i) {
                $d = $i['o'] ?? null;
                if ($i['t'] !== 0 || isset($ada[$d]) || ! isset($layanan[$d], $struktur['device'][$d]) || ($struktur['device'][$d]['mati'] ?? false)) {
                    continue;
                }
                $ada[$d] = true;
                // 2 = down, 3 = down yang sudah ditandai (acknowledged).
                $k = array_diff(array_column($layanan[$d], 0), [2, 3]) === [] ? 'down' : 'up';
                $baris['jumlah']++;
                $baris[$k]++;
                $semua[$d] = ['k' => $k, 'nama' => trim($struktur['device'][$d]['n'] ?? '') ?: '(unknown)', 'peta' => $baris['nama'], 'sejak' => max(array_column($layanan[$d], 1))];
            }
            $peta[] = $baris;
        }
        usort($semua, fn ($a, $b) => $b['sejak'] <=> $a['sejak']);
        $pilih = fn (string $k) => array_values(array_filter($semua, fn ($t) => $t['k'] === $k));
        $baru = fn (array $t) => array_map(fn ($x) => array_diff_key($x, ['k' => 1]), array_slice($t, 0, self::TERBARU));
        [$up, $down] = [$pilih('up'), $pilih('down')];
        usort($peta, fn ($a, $b) => $b['jumlah'] <=> $a['jumlah']);

        return ['jumlah' => count($semua), 'up' => count($up), 'down' => count($down), 'peta' => $peta, 'up_baru' => $baru($up), 'down_baru' => $baru($down)];
    }

    private static function rapi(string $nama): string
    {
        return mb_strtolower(trim($nama));
    }
}
