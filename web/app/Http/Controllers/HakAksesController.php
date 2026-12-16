<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\MenuSamping;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Mengatur halaman yang boleh dibuka tiap role dan tiap akun. Dijaga middleware PeriksaAkses: hanya Administrator. */
class HakAksesController extends Controller
{
    public function __construct(private MenuSamping $menu) {}

    public function index(): View
    {
        return view('hak-akses', [
            'pilihan' => $this->menu->pilihan(),
            'roles' => Role::withCount('users')->orderByDesc('admin')->orderBy('nama')->get(),
            'akun' => User::with('role')->orderBy('name')->get(),
        ]);
    }

    public function simpanRole(Request $request, ?Role $role = null): RedirectResponse
    {
        $role ??= new Role;
        $data = $request->validateWithBag('role', [
            'nama' => ['required', 'string', 'max:100', Rule::unique('roles')->ignore($role)],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], ['nama.unique' => __('Nama role ini sudah dipakai.')]);

        $role->fill($data + ['halaman' => $role->admin ? null : $this->halaman($request)])->save();

        return $this->kembali('role')->with('sukses', __('Role :nama berhasil disimpan.', ['nama' => $role->label()]));
    }

    public function hapusRole(Role $role): RedirectResponse
    {
        if ($role->admin || $role->bawaan) {
            return $this->kembali('role')->with('gagal', __('Role bawaan tidak bisa dihapus.'));
        }

        if ($n = $role->users()->count()) {
            return $this->kembali('role')->with('gagal', __('Role :nama masih dipakai :n akun. Pindahkan akunnya ke role lain dulu.', ['nama' => $role->label(), 'n' => $n]));
        }

        $role->delete();

        return $this->kembali('role')->with('sukses', __('Role :nama berhasil dihapus.', ['nama' => $role->label()]));
    }

    public function simpanAkun(Request $request, User $user): RedirectResponse
    {
        $request->validateWithBag('akun', ['role_id' => ['required', 'integer', Rule::exists('roles', 'id')]]);
        $role = Role::findOrFail($request->integer('role_id'));

        if (! $role->admin && $user->adminTerakhir()) {
            return $this->kembali('akun')->with('gagal', __('Akun ini Administrator terakhir. Jadikan akun lain Administrator dulu.'));
        }

        $khusus = ! $role->admin && $request->boolean('khusus');
        $user->forceFill(['role_id' => $role->id, 'halaman' => $khusus ? $this->halaman($request) : null])->save();

        // Admin yang menurunkan role-nya sendiri tidak bisa lagi membuka halaman ini.
        $tujuan = $user->is($request->user()) && ! $role->admin ? to_route('dashboard') : $this->kembali('akun');

        return $tujuan->with('sukses', __('Hak akses akun :nama berhasil disimpan.', ['nama' => $user->name]));
    }

    /** Hanya halaman yang terdaftar di config/menu.php. */
    private function halaman(Request $request): array
    {
        return array_values(array_intersect($this->menu->kunci(), (array) $request->input('halaman', [])));
    }

    private function kembali(string $tab): RedirectResponse
    {
        return redirect()->to(route('hak-akses').'#'.$tab);
    }
}
