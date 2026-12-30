<?php

namespace App\Http\Controllers;

use App\Models\Modul;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Modul Pembelajaran: modul berisi judul-judul, dan setiap judul berisi bab sebanyak yang diinginkan. Cara kerjanya sama dengan SOP. */
class ModulController extends SopController
{
    protected const MODEL = Modul::class;

    protected const RUTE = 'modul';

    protected const MAKS_ISI = 20000;

    protected const KATA = [
        'Judul SOP wajib diisi.' => 'Judul wajib diisi.',
        'Isi minimal satu langkah.' => 'Isi minimal satu bab.',
        'Maksimal :max langkah.' => 'Maksimal :max bab.',
        ':x sudah selesai dan masuk ke bukunya.' => ':x sudah selesai dan masuk ke modulnya.',
        'SOP yang sudah selesai harus punya minimal satu langkah.' => 'Judul yang sudah selesai harus punya minimal satu bab.',
    ];

    /** Satu judul selalu dibaca di dalam modulnya. */
    public function lihat(Request $request, int $sop): RedirectResponse
    {
        return redirect()->to(Modul::terlihat($request->user())->findOrFail($sop)->alamat());
    }
}
