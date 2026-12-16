<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Role beserta halaman yang boleh dibukanya. Role dengan 'admin' selalu bisa membuka semua halaman. */
#[Fillable(['nama', 'keterangan', 'halaman'])]
class Role extends Model
{
    protected function casts(): array
    {
        return ['admin' => 'boolean', 'bawaan' => 'boolean', 'halaman' => 'array'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Hanya nama role bawaan yang diterjemahkan; nama buatan admin ditampilkan apa adanya. */
    public function label(): string
    {
        return in_array($this->nama, ['Administrator', 'User'], true) ? __($this->nama) : $this->nama;
    }

    /** Role untuk akun yang baru mendaftar. Akun pertama menjadi Administrator supaya ada yang mengatur. */
    public static function untukPendaftar(): self
    {
        return self::where(User::admin()->exists() ? 'bawaan' : 'admin', true)->firstOrFail();
    }
}
