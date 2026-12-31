<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/** FTP Client: akun tersimpan. Password terenkripsi dengan APP_KEY dan tidak pernah dikirim ke browser. */
class FtpAkun extends Model
{
    protected $table = 'd_ftp_akun';

    protected $fillable = ['nama', 'protokol', 'host', 'port', 'username', 'password', 'folder_awal', 'pasif', 'dibuat_oleh'];

    protected $hidden = ['password'];

    protected $casts = ['port' => 'integer', 'pasif' => 'boolean'];

    /** null = tidak bisa dibuka karena APP_KEY berbeda dengan saat disimpan. */
    public function bukaPassword(): ?string
    {
        try {
            return Crypt::decryptString((string) $this->password);
        } catch (DecryptException) {
            return null;
        }
    }

    /** Daftar untuk browser, tanpa password. */
    public static function daftar(): Collection
    {
        return self::orderBy('nama')->get(['id', 'nama', 'protokol', 'host', 'port', 'username', 'folder_awal', 'pasif', 'dibuat_oleh']);
    }
}
