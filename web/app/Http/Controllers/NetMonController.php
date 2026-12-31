<?php

namespace App\Http\Controllers;

use App\Models\NetMon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Data Teknis > NetMon: kartu link website monitoring, sama dengan halaman NetMon di portal dev.jwi.id. Formnya pop up di halaman yang sama. */
class NetMonController extends Controller
{
    public function index(): View
    {
        return view('netmon', ['netmon' => NetMon::orderBy('judul')->orderBy('id')->get()]);
    }

    public function simpan(Request $request, ?NetMon $data = null): RedirectResponse
    {
        // Alamat tanpa http(s):// dianggap https: "monitor.jwi.id" => "https://monitor.jwi.id".
        $link = $request->input('link');
        if (is_string($link) && $link !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $link)) {
            $request->merge(['link' => "https://{$link}"]);
        }

        // Hanya http/https, supaya tombol "Buka Link" tidak bisa berisi javascript: dan sejenisnya.
        $isi = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'link' => ['required', 'string', 'max:500', 'url:http,https'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ], [
            'link.url' => __('Link website tidak valid. Contoh: https://monitor.contoh.com'),
        ], ['judul' => __('Judul'), 'link' => __('Link Website'), 'keterangan' => __('Keterangan')]);

        $baru = $data === null;
        ($data ??= new NetMon)->fill($isi)->save();

        return to_route('netmon')->with('sukses', __($baru ? 'NetMon berhasil ditambahkan.' : 'NetMon berhasil diperbarui.'));
    }

    public function hapus(NetMon $data): RedirectResponse
    {
        $data->delete();

        return to_route('netmon')->with('sukses', __('NetMon berhasil dihapus.'));
    }
}
