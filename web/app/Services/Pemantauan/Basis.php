<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Query yang hasilnya larik biasa; parameter berupa larik diuraikan untuk IN ?. */
class Basis
{
    /** @return list<array<string, mixed>> */
    public static function semua(string $sql, array $param = []): array
    {
        $isi = [];
        $sql = preg_replace_callback('/\?/', function () use (&$param, &$isi) {
            $p = array_shift($param);
            $isi = array_merge($isi, is_array($p) ? array_values($p) : [$p]);

            return is_array($p) ? '('.implode(',', array_fill(0, count($p), '?')).')' : '?';
        }, $sql);

        return self::larik(DB::select($sql, $isi));
    }

    /** @return array<string, mixed>|null */
    public static function satu(string $sql, array $param = []): ?array
    {
        return self::semua($sql, $param)[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public static function larik(array|Collection $baris): array
    {
        return array_map(fn ($b) => (array) $b, $baris instanceof Collection ? $baris->all() : $baris);
    }
}
