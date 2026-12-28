<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Akun login router, cloud, dan switch. Password disimpan terenkripsi memakai APP_KEY. */
#[Fillable(['jenis', 'ip', 'username', 'password', 'port', 'port_telnet', 'keterangan', 'tambahan'])]
class AksesPerangkat extends Model
{
    /** Kolom tiap sheet; urutannya sama dengan di layar dan saat menempel dari Excel. */
    public const KOLOM = [
        'router' => ['ip', 'username', 'password', 'port', 'keterangan'],
        'cloud' => ['username', 'password', 'keterangan'],
        'switch' => ['ip', 'username', 'password', 'port', 'port_telnet', 'keterangan'],
    ];

    protected $table = 'd_akses_perangkat';

    protected $hidden = ['password'];

    protected $casts = ['tambahan' => 'array'];

    /** null = tidak bisa dibuka karena APP_KEY berbeda dengan saat disimpan. */
    public function bukaPassword(): ?string
    {
        try {
            return Crypt::decryptString((string) $this->password);
        } catch (DecryptException) {
            return null;
        }
    }
}
