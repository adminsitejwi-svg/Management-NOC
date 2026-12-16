<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Daftar akun. Hanya Administrator yang boleh menghapus. */
class PenggunaController extends Controller
{
    public function index(Request $request): View
    {
        return view('pengguna', [
            'pengguna' => User::with('role')->orderBy('name')->get(),
            'bolehHapus' => $request->user()->isAdmin(),
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        // Sekaligus menjaga supaya selalu tersisa satu Administrator.
        if ($user->is($request->user())) {
            return to_route('pengguna')->with('gagal', __('Akun yang sedang dipakai tidak bisa dihapus dari sini.'));
        }

        $user->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return to_route('pengguna')->with('sukses', __('Akun :nama berhasil dihapus.', ['nama' => $user->name]));
    }
}
