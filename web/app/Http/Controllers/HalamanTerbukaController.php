<?php

namespace App\Http\Controllers;

use App\Http\Middleware\KeluarOtomatis;
use App\Http\Middleware\KeluarSaatDitutup;
use App\Services\HalamanTerbuka;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Laporan js/halaman-terbuka.js. */
class HalamanTerbukaController extends Controller
{
    public function buka(Request $request): Response|JsonResponse
    {
        if ((new HalamanTerbuka($request->session()))->buka($this->id($request))) {
            return response()->noContent();
        }
        KeluarOtomatis::keluar($request, KeluarSaatDitutup::pesan());

        return response()->json(['message' => KeluarSaatDitutup::pesan()], 401);
    }

    public function tutup(Request $request): Response
    {
        (new HalamanTerbuka($request->session()))->tutup($request->boolean('semua') ? null : $this->id($request));

        return response()->noContent();
    }

    private function id(Request $request): string
    {
        return $request->validate(['id' => ['required', 'string', 'alpha_num', 'size:12']])['id'];
    }
}
