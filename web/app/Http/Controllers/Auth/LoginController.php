<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\KeluarOtomatis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAKS_PERCOBAAN = 5;

    /** Gagal login dari satu alamat IP dengan email apa pun, supaya daftar email tidak bisa dicoba satu per satu. */
    private const MAKS_PER_IP = 30;

    private const JEDA_IP = 900;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower($request->string('email')->trim())]);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $kunci = 'login:'.$data['email'].'|'.$request->ip();

        $kunciIp = 'login-ip:'.$request->ip();
        $penuh = match (true) {
            RateLimiter::tooManyAttempts($kunciIp, self::MAKS_PER_IP) => $kunciIp,
            RateLimiter::tooManyAttempts($kunci, self::MAKS_PERCOBAAN) => $kunci,
            default => null,
        };

        if ($penuh !== null) {
            $detik = RateLimiter::availableIn($penuh);
            throw ValidationException::withMessages([
                'email' => __('Terlalu banyak percobaan. Coba lagi dalam :n detik.', ['n' => $detik]),
            ]);
        }

        if (! Auth::attempt($data, $request->boolean('remember'))) {
            RateLimiter::hit($kunci);
            RateLimiter::hit($kunciIp, self::JEDA_IP);
            throw ValidationException::withMessages(['email' => __('Email atau kata sandi salah.')]);
        }

        RateLimiter::clear($kunci);
        $request->session()->regenerate();

        return redirect()->intended($request->user()->halamanAwal())->with('sukses', __('Anda berhasil masuk.'));
    }

    public function destroy(Request $request): RedirectResponse|Response
    {
        // Dari js/keluar-otomatis.js; halamannya pindah ke login sendiri.
        if ($request->boolean('diam')) {
            KeluarOtomatis::keluar($request);

            return response()->noContent();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('sukses', __('Anda sudah keluar.'));
    }
}
