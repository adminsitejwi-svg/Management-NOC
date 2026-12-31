<?php

namespace App\Http\Middleware;

use App\Services\MenuSamping;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak halaman yang tidak dicentang di Hak Akses.
 * Rute dicocokkan dengan 'route' di config/menu.php: 'pengguna.hapus' mengikuti menu 'pengguna'.
 * Rute yang tidak punya menu hanya untuk Administrator.
 */
class PeriksaAkses
{
    public function __construct(private MenuSamping $menu) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $next($request);
        }

        $rute = (string) $request->route()->getName();
        $semua = $this->menu->semua();

        if ($rute === 'segera-hadir') {
            $halaman = $semua->firstWhere('slug', $request->route('slug'));
            if ($halaman === null) {
                return $next($request); // controller menjawab 404
            }
        } else {
            // Halaman kartu menu (Infrastructure) ikut izin salah satu halaman di dalamnya.
            $halaman = $semua->first(fn (array $m) => ($m['kartu'] ?? null) === $rute && $user->bisaMembuka($m))
                ?? $semua->first(fn (array $m) => isset($m['route']) && Str::is([$m['route'], $m['route'].'.*'], $rute));
        }

        if ($halaman !== null && $user->bisaMembuka($halaman)) {
            return $next($request);
        }

        abort_if(! $request->isMethod('get') || $request->expectsJson(), 403);

        $pertama = $semua->first($user->bisaMembuka(...));

        if ($pertama === null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('gagal', __('Akun Anda belum diberi akses ke halaman mana pun. Hubungi Administrator.'));
        }

        // Dashboard adalah tujuan umum (setelah login, logo), jadi cukup diteruskan tanpa pesan penolakan.
        if ($rute === 'dashboard') {
            $request->session()->reflash();

            return redirect($pertama['url']);
        }

        return redirect($pertama['url'])->with('gagal', __('Anda tidak punya akses ke halaman itu.'));
    }
}
