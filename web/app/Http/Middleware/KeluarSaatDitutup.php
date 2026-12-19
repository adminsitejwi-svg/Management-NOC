<?php

namespace App\Http\Middleware;

use App\Services\HalamanTerbuka;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Semua tab aplikasi sudah ditutup = harus login lagi, walaupun "Ingat saya" dicentang.
 * Tab yang ditutup dilaporkan js/halaman-terbuka.js; skrip itu juga menangani aplikasi browser yang dimatikan paksa.
 */
class KeluarSaatDitutup
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return $next($request);
        }
        $halaman = new HalamanTerbuka($request->session());

        if ($halaman->semuaDitutup() || ($halaman->belumAda() && Auth::viaRemember())) {
            KeluarOtomatis::keluar($request, self::pesan());

            return $request->expectsJson() ? response()->json(['message' => self::pesan()], 401) : redirect()->guest(route('login'));
        }

        $balasan = $next($request);
        if ($balasan->getStatusCode() >= 400 && $request->isMethod('get') && ! $request->expectsJson()) {
            $halaman->catatGalat();
        }

        return $balasan;
    }

    public static function pesan(): string
    {
        return __('Anda keluar otomatis karena halaman sudah ditutup. Silakan login lagi.');
    }
}
