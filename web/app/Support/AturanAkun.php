<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Aturan isian akun baru, dipakai halaman Tambah Akun dan perintah akun:admin. */
class AturanAkun
{
    /** @return array<string, list<mixed>> */
    public static function aturan(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'password' => ['required', 'string', 'confirmed', 'max:72', Password::min(8)],
        ];
    }
}
