<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Satu topologi: diagram draw.io (xml) dan gambar PNG-nya. Gambar tidak di folder public, jadi hanya terbuka lewat Hak Akses. */
#[Fillable(['nama', 'keterangan', 'xml', 'gambar', 'created_by', 'updated_by'])]
class Topologi extends Model
{
    protected $table = 'd_topologi';

    public function adaGambar(): bool
    {
        return $this->gambar !== null && Storage::disk('local')->exists($this->gambar);
    }

    /** ?v= berubah setiap kali diagram disimpan, supaya browser tidak memakai gambar lama. */
    public function alamatGambar(): string
    {
        return route('topologi.gambar', ['topologi' => $this, 'v' => pathinfo((string) $this->gambar, PATHINFO_FILENAME)]);
    }

    public function ekstensiGambar(): string
    {
        return strtoupper(pathinfo((string) $this->gambar, PATHINFO_EXTENSION) ?: 'png');
    }

    public function waktu(): string
    {
        return $this->updated_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i') ?? '-';
    }
}
