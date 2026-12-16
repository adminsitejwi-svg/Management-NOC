<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// role_id dan halaman sengaja tidak di sini: hanya diubah lewat halaman Hak Akses.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
            'halaman' => 'array',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Semua akun Administrator yang emailnya sudah diverifikasi. */
    public static function admin(): Builder
    {
        return self::whereNotNull('email_verified_at')->whereRelation('role', 'admin', true);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->role?->admin;
    }

    /** Tanpa Administrator tidak ada lagi yang bisa mengatur hak akses. */
    public function adminTerakhir(): bool
    {
        return $this->isAdmin() && self::admin()->whereKeyNot($this->id)->doesntExist();
    }

    /** Halaman yang boleh dibuka: pilihan khusus akun ini, atau mengikuti role. */
    public function halamanBoleh(): array
    {
        return $this->halaman ?? $this->role?->halaman ?? [];
    }

    /** @param array<string, mixed> $menu satu menu dari MenuSamping */
    public function bisaMembuka(array $menu): bool
    {
        return $this->isAdmin() || (! ($menu['admin'] ?? false) && in_array($menu['slug'], $this->halamanBoleh(), true));
    }

    /** Halaman yang dibuka setelah masuk. Tanpa akses ke Dashboard, PeriksaAkses meneruskan ke halaman pertama yang boleh. */
    public function halamanAwal(): string
    {
        return route('dashboard');
    }
}
