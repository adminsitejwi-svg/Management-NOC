<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower($request->string('email')->trim())]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'password' => ['required', 'string', 'confirmed', 'max:72', Password::min(8)],
        ]);

        // Role tidak dipilih sendiri; Administrator mengaturnya di halaman Hak Akses.
        $user = (new User($data))->role()->associate(Role::untukPendaftar());
        $user->save();
        Auth::login($user);
        $request->session()->regenerate();

        // Kode verifikasi dikirim saat halaman itu dibuka.
        return to_route('verification.notice')->with('sukses', __('Akun berhasil dibuat.'));
    }
}
