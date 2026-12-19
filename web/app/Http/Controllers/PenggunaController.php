<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Support\AturanAkun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Daftar akun. Hanya Administrator yang boleh menambah dan menghapus; tidak ada pendaftaran sendiri. */
class PenggunaController extends Controller
{
    public function index(Request $request): View
    {
        return view('pengguna', [
            'pengguna' => User::with('role')->orderBy('name')->get(),
            'admin' => $request->user()->isAdmin(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('pengguna-tambah', ['roles' => Role::orderByDesc('admin')->orderBy('nama')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $request->merge(['email' => Str::lower($request->string('email')->trim())]);
        $data = $request->validate(AturanAkun::aturan() + [
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);

        $user = (new User($data))->role()->associate(Role::findOrFail($data['role_id']));
        $user->save();

        return to_route('pengguna')->with('sukses', __('Akun :nama berhasil dibuat.', ['nama' => $user->name]));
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
