<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PilihBahasa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BahasaController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['bahasa' => ['required', Rule::in(PilihBahasa::BAHASA)]]);

        // 'tetap': di halaman kode verifikasi, ganti bahasa tidak mengulang waktu.
        return back()->with('tetap', true)->withCookie(cookie()->forever('bahasa', $data['bahasa']));
    }
}
