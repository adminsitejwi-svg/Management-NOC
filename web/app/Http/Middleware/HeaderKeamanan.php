<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Perlindungan di browser untuk semua halaman: skrip dari situs lain ditolak, halaman tidak bisa ditempel di situs lain.
 * 'unsafe-inline' masih perlu karena beberapa halaman memakai onchange dan gaya di dalam HTML.
 */
class HeaderKeamanan
{
    private const CSP = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline'",
        "style-src 'self' 'unsafe-inline'",
        "img-src 'self' data: blob:",
        "font-src 'self' data:",
        "connect-src 'self'",
        "frame-src 'self' https://embed.diagrams.net", // editor topologi dan cadangannya
        "worker-src 'self' blob:",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ];

    /** Pustaka yang dimuat Wiki JWI dan Link GDOC dari luar; hanya diizinkan di kedua halaman itu, dan hanya paket ini. */
    private const PUSTAKA = [
        'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/',
        'https://cdn.jsdelivr.net/npm/sweetalert2@11',
        'https://cdn.jsdelivr.net/npm/tinymce@6.8.5/',
        'https://cdn.jsdelivr.net/npm/marked@12.0.2/',
        'https://cdn.jsdelivr.net/npm/dompurify@3.1.6/',
        'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/',
    ];

    /** Gambar peta di form Data Toko. */
    private const PETA = ' https://tile.openstreetmap.org https://server.arcgisonline.com';

    public function handle(Request $request, Closure $next): Response
    {
        $balasan = $next($request);
        $https = str_starts_with((string) config('app.url'), 'https://');
        $toko = $request->is('alfamidi/*', 'lawson/*');
        $header = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation='.($toko ? '(self)' : '()').', payment=(), usb=()',
        ];
        if (str_starts_with((string) $balasan->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $header['Content-Security-Policy'] = implode('; ', match (true) {
                $request->is('wiki', 'wiki/*', 'link-gdoc', 'link-gdoc/*') => preg_replace('/^(script|style|font)-src .*/', '$0 '.implode(' ', self::PUSTAKA), self::CSP),
                $toko => preg_replace('/^img-src .*/', '$0'.self::PETA, self::CSP),
                // Halaman galat Laravel memakai eval; hanya muncul saat APP_DEBUG=true, jadi tidak pernah di internet.
                config('app.debug') && $balasan->isServerError() => preg_replace('/^script-src .*/', "$0 'unsafe-eval'", self::CSP),
                default => self::CSP,
            });
        }
        // Browser mengabaikannya bila halaman dibuka lewat http.
        if ($https) {
            $header['Strict-Transport-Security'] = 'max-age=31536000';
        }
        foreach ($header as $nama => $isi) {
            if (! $balasan->headers->has($nama)) {
                $balasan->headers->set($nama, $isi);
            }
        }
        @header_remove('X-Powered-By');

        return $balasan;
    }
}
