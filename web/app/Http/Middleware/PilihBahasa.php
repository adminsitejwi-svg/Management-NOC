<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Memakai bahasa yang dipilih lewat bendera di navbar atau di halaman akun. */
class PilihBahasa
{
    public const BAHASA = ['id', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $bahasa = $request->cookie('bahasa');

        if (in_array($bahasa, self::BAHASA, true)) {
            app()->setLocale($bahasa);
        }

        return $next($request);
    }
}
