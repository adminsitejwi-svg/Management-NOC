<?php

namespace App\Services\Wiki;

use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Bagian query builder CodeIgniter yang dipakai wiki. Lihat Basis. */
class Tabel
{
    private Builder $q;

    /** @var list<Builder> query luar selama groupStart() belum ditutup */
    private array $luar = [];

    private ?Collection $hasil = null;

    public function __construct(private string $nama)
    {
        $this->q = DB::table(str_replace(' ', ' as ', $nama));
    }

    public static function polosLike(string $nilai): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $nilai);
    }

    // ---------------- syarat

    public function where(string|array $kolom, mixed $nilai = null, ?bool $escape = null): static
    {
        return $this->syarat('and', $kolom, $nilai);
    }

    public function orWhere(string|array $kolom, mixed $nilai = null, ?bool $escape = null): static
    {
        return $this->syarat('or', $kolom, $nilai);
    }

    private function syarat(string $hubung, string|array $kolom, mixed $nilai): static
    {
        if (is_array($kolom)) {
            foreach ($kolom as $k => $v) {
                $this->syarat($hubung, $k, $v);
            }
        } elseif (preg_match('/^([\w.]+)(?:\s*(!=|<=|>=|<|>|=))?$/', trim($kolom), $m)) {
            $this->q->where($m[1], $m[2] ?? '=', $nilai, $hubung);
        } else {
            $this->q->whereRaw($kolom, [], $hubung); // syarat lengkap, mis. "hapus_id = id" atau "EXISTS (...)"
        }

        return $this;
    }

    public function whereIn(string $kolom, array $nilai): static
    {
        $this->q->whereIn($kolom, $nilai);

        return $this;
    }

    public function orWhereIn(string $kolom, array $nilai): static
    {
        $this->q->orWhereIn($kolom, $nilai);

        return $this;
    }

    public function whereNotIn(string $kolom, array $nilai): static
    {
        $this->q->whereNotIn($kolom, $nilai);

        return $this;
    }

    public function like(string $kolom, string $nilai, string $sisi = 'both', string $hubung = 'and'): static
    {
        $this->q->whereRaw($this->q->getGrammar()->wrap($kolom)." LIKE ? ESCAPE '!'", [($sisi === 'after' ? '' : '%').self::polosLike($nilai).'%'], $hubung);

        return $this;
    }

    public function orLike(string $kolom, string $nilai): static
    {
        return $this->like($kolom, $nilai, 'both', 'or');
    }

    public function groupStart(): static
    {
        $this->luar[] = $this->q;
        $this->q = $this->q->forNestedWhere();

        return $this;
    }

    public function groupEnd(): static
    {
        $this->q = array_pop($this->luar)->addNestedWhereQuery($this->q);

        return $this;
    }

    // ---------------- bentuk hasil

    public function select(string $kolom, ?bool $escape = null): static
    {
        $this->q->selectRaw($kolom);

        return $this;
    }

    public function selectMax(string $kolom): static
    {
        return $this->select("MAX({$kolom}) AS {$kolom}");
    }

    public function distinct(): static
    {
        $this->q->distinct();

        return $this;
    }

    public function join(string $tabel, string $syarat, string $jenis = 'inner'): static
    {
        $this->q->join(str_replace(' ', ' as ', $tabel), fn ($j) => $j->whereRaw($syarat), type: $jenis);

        return $this;
    }

    public function groupBy(string $kolom): static
    {
        $this->q->groupByRaw($kolom);

        return $this;
    }

    public function orderBy(string $kolom, string $arah = 'ASC', ?bool $escape = null): static
    {
        $this->q->orderByRaw($kolom.' '.$arah);

        return $this;
    }

    public function limit(int $jumlah, int $lewati = 0): static
    {
        $this->q->limit($jumlah)->offset($lewati);

        return $this;
    }

    // ---------------- baca

    public function get(): static
    {
        $this->hasil = $this->q->get();

        return $this;
    }

    /** @return list<array<string, mixed>> */
    public function getResultArray(): array
    {
        return $this->hasil->map(fn ($b) => (array) $b)->all();
    }

    public function getRowArray(): ?array
    {
        return $this->hasil->isEmpty() ? null : (array) $this->hasil->first();
    }

    /** Baris satu per satu, untuk isi yang besar. */
    public function baris(): Generator
    {
        foreach ($this->q->cursor() as $b) {
            yield (array) $b;
        }
    }

    public function countAllResults(bool $reset = true): int
    {
        return (clone $this->q)->count();
    }

    // ---------------- tulis

    public function insert(array $data): bool
    {
        return $this->q->insert($data);
    }

    public function insertBatch(array $data): bool
    {
        return $this->q->insert($data);
    }

    public function update(array $data): int
    {
        return $this->q->update($data);
    }

    public function delete(): int
    {
        return $this->q->delete();
    }

    /** Tambah, atau ganti baris yang kuncinya sama. */
    public function replace(array $data): void
    {
        DB::insert('REPLACE INTO '.$this->nama.' ('.implode(', ', array_keys($data)).') VALUES ('.implode(', ', array_fill(0, count($data), '?')).')', array_values($data));
    }
}
