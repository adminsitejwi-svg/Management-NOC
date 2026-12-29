<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Data Pelanggan (Master Data): nama vendor, CID, dan note. */
class PelangganController extends Controller
{
    public function index(Request $request): View
    {
        $daftarVendor = Pelanggan::daftarVendor();
        // Vendor yang tidak dikenal = semua vendor.
        $dicari = $request->query('vendor');
        $vendor = is_string($dicari) ? $daftarVendor->first(fn (string $v) => mb_strtolower($v) === mb_strtolower($dicari), '') : '';
        $teks = fn (?string $s) => ['t' => $s ?: '-', 'u' => (string) $s];

        return view('pelanggan.index', [
            'daftarVendor' => $daftarVendor,
            'vendor' => $vendor,
            'baris' => Pelanggan::when($vendor !== '', fn ($q) => $q->where('nama_vendor', $vendor))->orderBy('nama_vendor')->orderBy('cid')->get()->map(fn (Pelanggan $p) => [
                'id' => $p->id,
                'isi' => [$teks($p->nama_vendor), $teks($p->cid), $teks($p->note)],
                'dibuat' => $p->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            ]),
        ]);
    }

    public function form(Request $request, ?Pelanggan $pelanggan = null): View
    {
        return view('pelanggan.form', [
            'p' => $pelanggan,
            'vendor' => is_string($request->query('vendor')) ? $request->query('vendor') : null,
            'saran' => Pelanggan::daftarVendor(),
        ]);
    }

    public function simpan(Request $request, ?Pelanggan $pelanggan = null): RedirectResponse
    {
        $isi = $request->validate([
            'nama_vendor' => ['required', 'string', 'max:150'],
            'cid' => ['required', 'string', 'max:100', Rule::unique(Pelanggan::class)->where('nama_vendor', $request->input('nama_vendor'))->ignore($pelanggan)],
            'note' => ['nullable', 'string', 'max:5000'],
        ], [
            'cid.unique' => __('CID ini sudah ada pada vendor tersebut.'),
        ], ['nama_vendor' => __('Nama Vendor'), 'cid' => 'CID', 'note' => 'Note']);

        $baru = $pelanggan === null;
        ($pelanggan ??= new Pelanggan)->fill($isi)->save();

        return to_route('pelanggan', ['vendor' => $pelanggan->nama_vendor])->with('sukses', __($baru ? 'Data pelanggan :x berhasil ditambahkan.' : 'Data pelanggan :x berhasil diperbarui.', ['x' => $pelanggan->cid]));
    }

    public function hapus(Pelanggan $pelanggan): RedirectResponse
    {
        $pelanggan->delete();

        return to_route('pelanggan', ['vendor' => $pelanggan->nama_vendor])->with('sukses', __('Data pelanggan :x berhasil dihapus.', ['x' => $pelanggan->cid]));
    }
}
