<?php

namespace App\Http\Controllers;

use App\Services\Pemantauan\Judul;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Waktu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Judul & sub judul di halaman PT, serta memasukkan device yang sudah terdaftar ke dalamnya. */
class PemantauanJudulController extends Controller
{
    /** Tambah ($judul kosong), atau ubah nama / pindahkan ke induk lain beserta seluruh isinya. */
    public function simpan(Request $request, string $pt, ?int $judul = null): RedirectResponse
    {
        $pohon = $this->pohon($pt);
        abort_if($judul !== null && ! isset($pohon[$judul]), 404);
        $nama = Str::squish((string) $request->input('nama'));
        $induk = $request->integer('parent_id');

        if ($galat = $this->periksa($pohon, $nama, $induk, $judul)) {
            return $this->kembali($pt, $judul ?? $induk)->with('gagal', $galat);
        }

        $sekarang = Waktu::format('Y-m-d H:i:s');
        $data = ['parent_id' => $induk ?: null, 'nama' => $nama, 'updated_at' => $sekarang];
        if ($judul) {
            DB::table(Judul::TABEL)->where('id', $judul)->update($data);
        } else {
            $baru = DB::table(Judul::TABEL)->insertGetId($data + ['pt' => $pt, 'created_at' => $sekarang]);
        }

        return $this->kembali($pt, $judul ?? $baru)->with('sukses', __($judul ? 'Judul :nama berhasil diperbarui.' : 'Judul :nama berhasil ditambahkan.', ['nama' => $nama]));
    }

    private function periksa(array $pohon, string $nama, int $induk, ?int $id): ?string
    {
        if ($nama === '') {
            return __('Nama judul wajib diisi.');
        }
        if (mb_strlen($nama) > 150) {
            return __('Nama judul maksimal 150 karakter.');
        }
        if ($induk && ! isset($pohon[$induk])) {
            return __('Induk judul tidak ditemukan.');
        }
        if ($id && $induk && ($induk === $id || in_array($id, $pohon[$induk]['leluhur'], true))) {
            return __('Judul tidak bisa dipindah ke dirinya sendiri atau ke sub judul di bawahnya.');
        }
        foreach ($pohon as $j) {
            if ($j['id'] !== $id && (int) $j['parent_id'] === $induk && mb_strtolower($j['nama']) === mb_strtolower($nama)) {
                return __('":nama" sudah ada di tempat yang sama.', ['nama' => $nama]);
            }
        }

        return null;
    }

    /** Hanya judul yang sudah kosong. */
    public function hapus(string $pt, int $judul): RedirectResponse
    {
        $j = $this->pohon($pt)[$judul] ?? abort(404);
        if ($j['punyaAnak']) {
            return $this->kembali($pt, $judul)->with('gagal', __(':nama masih punya sub judul. Hapus atau pindahkan sub judulnya dulu.', ['nama' => $j['nama']]));
        }
        if ($n = DB::table(Perangkat::TABEL)->where('judul_id', $judul)->count()) {
            return $this->kembali($pt, $judul)->with('gagal', __(':nama masih berisi :n device. Pindahkan device-nya dulu.', ['nama' => $j['nama'], 'n' => $n]));
        }
        DB::table(Judul::TABEL)->delete($judul);

        return $this->kembali($pt, $j['parent_id'])->with('sukses', __('Judul :nama berhasil dihapus.', ['nama' => $j['nama']]));
    }

    /** Pindahkan device yang sudah terdaftar ke judul / sub judul di PT ini. */
    public function tempatkan(Request $request, string $pt): RedirectResponse
    {
        $judul = $request->integer('judul_id');
        if (! isset($this->pohon($pt)[$judul])) {
            return $this->kembali($pt)->with('gagal', __('Pilih judul / sub judul untuk device ini.'));
        }
        $n = DB::table(Perangkat::TABEL)->whereIn('id', array_map('intval', (array) $request->input('device')))->update(['pt' => $pt, 'judul_id' => $judul]);

        return $this->kembali($pt, $judul)->with(...($n ? ['sukses', __(':n device berhasil dimasukkan.', ['n' => $n])] : ['gagal', __('Pilih minimal satu device.')]));
    }

    private function pohon(string $pt): array
    {
        abort_unless(isset(Judul::PT[$pt]), 404);

        return Judul::pohon($pt);
    }

    private function kembali(string $pt, ?int $judul = null): RedirectResponse
    {
        return to_route('pemantauan.pt', array_filter(['pt' => $pt, 'judul' => $judul]));
    }
}
