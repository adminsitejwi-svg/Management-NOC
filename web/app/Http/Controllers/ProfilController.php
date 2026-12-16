<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Halaman Account Settings. Nama dan email hanya ditampilkan; yang bisa diubah kata sandinya. */
class ProfilController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profil', ['user' => $request->user()]);
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => Str::lower($request->string('email')->trim())]);

        $data = $request->validateWithBag('sandi', [
            'email' => ['required', 'email', Rule::in([$user->email])],
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', 'max:72', Password::min(8)],
        ], ['email.in' => __('Email ini bukan email akun Anda.')]);

        $user->forceFill([
            'password' => $data['password'],
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        // Perangkat lain harus masuk lagi dengan kata sandi baru; perangkat ini tetap masuk.
        $request->session()->regenerate();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();

        return to_route('profil')->with('sukses', __('Kata sandi berhasil diganti.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('hapus', ['current_password' => ['required', 'string', 'current_password']]);

        $user = $request->user();
        if ($user->adminTerakhir() && User::whereKeyNot($user->id)->exists()) {
            return to_route('profil')->with('gagal', __('Akun ini Administrator terakhir. Jadikan akun lain Administrator dulu.'));
        }

        Auth::logout(); // sebelum dihapus, karena logout ikut menyimpan data pengguna
        $user->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('sukses', __('Akun berhasil dihapus.'));
    }
}
