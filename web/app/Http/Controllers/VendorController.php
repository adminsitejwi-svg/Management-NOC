<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Data Vendor (Master Data): nama vendor, CID, dan note. */
class VendorController extends Controller
{
    public function index(): View
    {
        $teks = fn (?string $s) => ['t' => $s ?: '-', 'u' => (string) $s];

        return view('vendor-data.index', [
            'baris' => Vendor::orderBy('nama_vendor')->orderBy('cid')->get()->map(fn (Vendor $p) => [
                'id' => $p->id,
                'isi' => [$teks($p->nama_vendor), $teks($p->cid), $teks($p->note)],
                'dibuat' => $p->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            ]),
        ]);
    }

    public function form(?Vendor $data = null): View
    {
        return view('vendor-data.form', [
            'p' => $data,
            'saran' => Vendor::daftarVendor(),
        ]);
    }

    public function simpan(Request $request, ?Vendor $data = null): RedirectResponse
    {
        $isi = $request->validate([
            'nama_vendor' => ['required', 'string', 'max:150'],
            'cid' => ['required', 'string', 'max:100', Rule::unique(Vendor::class)->where('nama_vendor', $request->input('nama_vendor'))->ignore($data)],
            'note' => ['nullable', 'string', 'max:5000'],
        ], [
            'cid.unique' => __('CID ini sudah ada pada vendor tersebut.'),
        ], ['nama_vendor' => __('Nama Vendor'), 'cid' => 'CID', 'note' => 'Note']);

        $baru = $data === null;
        ($data ??= new Vendor)->fill($isi)->save();

        return to_route('vendor')->with('sukses', __($baru ? 'Data vendor :x berhasil ditambahkan.' : 'Data vendor :x berhasil diperbarui.', ['x' => $data->cid]));
    }

    public function hapus(Vendor $data): RedirectResponse
    {
        $data->delete();

        return to_route('vendor')->with('sukses', __('Data vendor :x berhasil dihapus.', ['x' => $data->cid]));
    }
}
