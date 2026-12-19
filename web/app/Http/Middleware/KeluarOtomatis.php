<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengeluarkan akun yang tidak ada aktivitasnya selama config('session.diam') menit.
 * js/keluar-otomatis.js yang membawa halaman ke login; di sini dijaga untuk laptop yang sempat tidur atau tab yang ditutup.
 * Permintaan JSON berkala (status, grafik, live) bukan aktivitas. Aktivitas = membuka halaman atau kabar dari rute 'aktivitas'.
 */
class KeluarOtomatis
{
    /** Browser memberi kabar paling sering semenit sekali, jadi catatan server bisa tertinggal sebanyak itu. */
    private const KELONGGARAN = 90;

    public function handle(Request $request, Closure $next): Response
    {
        $batas = config('session.diam') * 60;

        if ($batas <= 0) {
            return $next($request);
        }

        $sesi = $request->session();
        // Di cache juga, karena permintaan live yang lama menyimpan kembali isi sesi yang dibacanya di awal.
        $kunci = 'aktivitas:'.$sesi->getId();
        $kini = now()->timestamp;
        $terakhir = max((int) $sesi->get('aktivitas'), (int) Cache::get($kunci));

        // Sesinya sudah habis dan masuk lagi lewat "Ingat saya": berarti sudah lama ditinggal.
        if ($terakhir ? $kini - $terakhir > $batas + self::KELONGGARAN : Auth::viaRemember()) {
            self::keluar($request);

            return $request->expectsJson() ? response()->json(['message' => self::pesan()], 401) : redirect()->guest(route('login'));
        }

        if (! $terakhir || ! $request->expectsJson() || $request->routeIs('aktivitas')) {
            $sesi->put('aktivitas', $kini);
            Cache::put($kunci, $kini, $batas + self::KELONGGARAN);
        }

        return $next($request);
    }

    /** Hanya perangkat ini; perangkat lain milik akun yang sama tetap masuk. */
    public static function keluar(Request $request, ?string $pesan = null): void
    {
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('info', $pesan ?? self::pesan());
    }

    private static function pesan(): string
    {
        return __('Anda keluar otomatis karena tidak ada aktivitas selama :n menit. Silakan login lagi.', ['n' => config('session.diam')]);
    }
}
