<?php

namespace App\Http\Controllers;

use App\Models\Vlan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Data Teknis > Data VLAN: VLAN per lokasi / POP beserta mapping perangkatnya.
 * Data dan aturannya sama dengan Data VLAN di portal dev.jwi.id; tampilannya sengaja dibuat berbeda (js/vlan.js).
 */
class VlanController extends Controller
{
    /** Pilihan dropdown; jenis layanan, vendor, dan mode port boleh juga diisi manual. */
    public const JENIS = ['Corporate', 'Retail', 'Management', 'Monitoring', 'Backbone', 'Interkoneksi'];

    public const STATUS = ['Aktif', 'Non Aktif'];

    public const VENDOR = ['MikroTik', 'Cisco', 'Huawei', 'Juniper', 'Arista', 'ZTE', 'HSGQ'];

    public const MODE = ['Access', 'Trunk', 'Routed'];

    private const PERANGKAT = ['nama_perangkat', 'vendor', 'interface_port', 'mode_port', 'keterangan'];

    public function index(Request $request): View
    {
        return view('vlan', [
            'vlan' => Vlan::with('perangkat')->get()
                ->sortBy([fn (Vlan $a, Vlan $b) => strnatcasecmp($a->lokasi_pop, $b->lokasi_pop) ?: $a->vlan_id <=> $b->vlan_id])->values()
                ->map(fn (Vlan $v) => $v->only('id', 'vlan_id', 'nama_vlan', 'jenis_layanan', 'lokasi_pop', 'status', 'keterangan') + [
                    'dibuat' => $v->created_at?->timezone('Asia/Jakarta')->translatedFormat('j F Y H:i'),
                    'perangkat' => $v->perangkat->map->only(self::PERANGKAT),
                ]),
            // Ditolak server: pop up-nya dibuka lagi dengan isian terakhir.
            'lama' => session()->has('errors') ? Arr::only($request->old(), ['id', 'vlan_id', 'nama_vlan', 'jenis_layanan', 'lokasi_pop', 'status', 'keterangan', 'perangkat']) : null,
        ]);
    }

    public function simpan(Request $request, ?Vlan $vlan = null): RedirectResponse
    {
        // Baris perangkat yang semua isiannya kosong dilewati.
        $request->merge(['perangkat' => collect($request->input('perangkat'))->filter(fn ($p) => is_array($p) && array_filter(Arr::only($p, self::PERANGKAT)))->values()->all()]);
        $dobel = __('VLAN ID ini sudah ada di lokasi / POP tersebut.');
        $isi = $request->validate([
            'vlan_id' => ['bail', 'required', 'integer', 'between:1,4094', Rule::unique(Vlan::class)->where('lokasi_pop', is_string($request->input('lokasi_pop')) ? $request->input('lokasi_pop') : '')->ignore($vlan)],
            'nama_vlan' => ['required', 'string', 'max:150'],
            'jenis_layanan' => ['required', 'string', 'max:100'],
            'lokasi_pop' => ['required', 'string', 'max:150'],
            'status' => ['required', Rule::in(self::STATUS)],
            'keterangan' => ['nullable', 'string', 'max:5000'],
            'perangkat' => ['array', 'max:500'],
            'perangkat.*.nama_perangkat' => ['required', 'string', 'max:150'],
            'perangkat.*.vendor' => ['nullable', 'string', 'max:100'],
            'perangkat.*.interface_port' => ['nullable', 'string', 'max:150'],
            'perangkat.*.mode_port' => ['nullable', 'string', 'max:50'],
            'perangkat.*.keterangan' => ['nullable', 'string', 'max:5000'],
        ], [
            'vlan_id.integer' => __('VLAN ID harus angka 1 - 4094.'),
            'vlan_id.between' => __('VLAN ID harus angka 1 - 4094.'),
            'vlan_id.unique' => $dobel,
            'perangkat.*.nama_perangkat.required' => __('Nama Perangkat pada mapping baris :position wajib diisi.'),
        ], [
            'vlan_id' => 'VLAN ID', 'nama_vlan' => __('Nama VLAN'), 'jenis_layanan' => __('Jenis Layanan'), 'lokasi_pop' => __('Lokasi / POP'), 'keterangan' => __('Keterangan'),
            'perangkat.*.nama_perangkat' => __('Nama Perangkat'), 'perangkat.*.vendor' => 'Vendor', 'perangkat.*.interface_port' => 'Interface / Port', 'perangkat.*.mode_port' => 'Mode Port', 'perangkat.*.keterangan' => __('Keterangan'),
        ]);
        $perangkat = $isi['perangkat'] ?? [];
        ksort($perangkat); // urutan hasil validasi bisa berubah kalau ada kolom yang hanya terisi di sebagian baris

        $baru = $vlan === null;
        $vlan ??= new Vlan;
        try {
            DB::transaction(function () use ($vlan, $isi, $perangkat) {
                $vlan->fill(Arr::except($isi, 'perangkat') + ['keterangan' => null])->save();
                $vlan->perangkat()->delete();
                $vlan->perangkat()->createMany(array_map(fn (array $p, int $i) => $p + ['urutan' => $i], $perangkat, array_keys($perangkat)));
            });
        } catch (UniqueConstraintViolationException) { // didahului akun lain
            throw ValidationException::withMessages(['vlan_id' => $dobel]);
        }

        return to_route('vlan')->with('sukses', __($baru ? 'Data VLAN berhasil ditambahkan.' : 'Data VLAN berhasil diperbarui.'));
    }

    public function hapus(Vlan $vlan): RedirectResponse
    {
        $vlan->delete(); // mapping perangkatnya ikut terhapus (cascade)

        return to_route('vlan')->with('sukses', __('Data VLAN berhasil dihapus.'));
    }
}
