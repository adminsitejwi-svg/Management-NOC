<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as Kumpulan;

/** Satu dokumen SOP. selesai_pada kosong = draft, hanya terlihat oleh pembuatnya. */
#[Fillable(['user_id', 'buku', 'bab', 'judul', 'keterangan', 'selesai_pada'])]
class Sop extends Model
{
    protected $table = 'd_sop';

    protected $casts = ['selesai_pada' => 'datetime'];

    public function langkah(): HasMany
    {
        return $this->hasMany(SopLangkah::class, 'sop_id')->orderBy('urutan')->orderBy('id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeTerlihat(Builder $q, User $akun): void
    {
        $q->where(function (Builder $q) use ($akun) {
            $q->whereNotNull('selesai_pada')->orWhere('user_id', $akun->id);
            if ($akun->isAdmin()) {
                $q->orWhereNull('user_id');
            }
        });
    }

    /**
     * Menyusun SOP seperti rak buku. Huruf besar/kecil tidak dibedakan; yang tanpa judul buku ada di urutan terakhir.
     *
     * @param  Collection<int, self>  $dokumen
     * @return Kumpulan<int, array{judul: ?string, sop: Collection<int, self>, bab: Kumpulan<int, array{judul: ?string, sop: Collection<int, self>}>}>
     */
    public static function susun(Collection $dokumen): Kumpulan
    {
        $kelompok = fn (Collection $c, string $kolom) => $c->sortBy('id')->groupBy(fn (self $s) => mb_strtolower($s->$kolom ?? ''))
            ->map(fn (Collection $isi) => ['judul' => $isi->first()->$kolom, 'sop' => $isi->values()])->values();

        return $kelompok($dokumen, 'buku')
            ->map(fn (array $b) => $b + ['bab' => $kelompok($b['sop'], 'bab')])
            ->sortBy(fn (array $b) => [$b['judul'] === null, mb_strtolower($b['judul'] ?? '')])->values();
    }

    /** Letaknya di halaman buku. */
    public function alamat(): string
    {
        return route('sop.buku', ['judul' => $this->buku]).'#sop-'.$this->id;
    }

    /** Teks yang dicari kotak pencarian di halaman daftar. */
    public function teksCari(): string
    {
        return mb_strtolower(implode(' ', [$this->buku, $this->bab, $this->judul, $this->keterangan, $this->pembuat?->name, ...$this->langkah->flatMap(fn (SopLangkah $l) => [$l->judul, $l->isi])]));
    }

    /** Hanya pembuatnya, sama seperti Daftar Tugas. Dokumen yang akun pembuatnya sudah dihapus diurus Administrator. */
    public function bisaDiubah(User $akun): bool
    {
        return $this->user_id === null ? $akun->isAdmin() : $this->user_id === $akun->id;
    }
}
