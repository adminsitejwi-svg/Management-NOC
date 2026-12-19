<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\AturanAkun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Untuk komputer baru: akun lain hanya bisa dibuat oleh Administrator di halaman Data Akun User. */
class BuatAdmin extends Command
{
    protected $signature = 'akun:admin';

    protected $description = 'Buat akun Administrator dari komputer server';

    public function handle(): int
    {
        $data = [
            'name' => trim((string) $this->ask('Nama')),
            'email' => Str::lower(trim((string) $this->ask('Email'))),
            'password' => (string) $this->secret('Kata sandi (minimal 8 karakter, tidak terlihat saat diketik)'),
            'password_confirmation' => (string) $this->secret('Ulangi kata sandi'),
        ];
        $cek = Validator::make($data, AturanAkun::aturan());

        if ($cek->fails()) {
            foreach ($cek->errors()->all() as $galat) {
                $this->error($galat);
            }

            return self::FAILURE;
        }

        (new User($cek->validated()))->role()->associate(Role::where('admin', true)->firstOrFail())->save();
        $this->info("Administrator {$data['email']} berhasil dibuat. Silakan login.");

        return self::SUCCESS;
    }
}
