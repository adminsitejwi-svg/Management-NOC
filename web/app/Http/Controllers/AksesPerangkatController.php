<?php

namespace App\Http\Controllers;

use App\Models\AksesKolom;
use App\Models\AksesPerangkat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Akses Perangkat, mengikuti halaman yang sama di portal dev.jwi.id: lembar seperti Excel (js/akses-perangkat.js).
 * Password tidak ikut dikirim saat halaman dibuka, hanya saat tombol "Tampilkan Password" ditekan.
 */
class AksesPerangkatController extends Controller
{
    private const MAKS_BARIS = 1000;

    private const MAKS_HURUF = ['ip' => 255, 'username' => 150, 'password' => 255, 'port' => 5, 'port_telnet' => 5, 'keterangan' => 255];

    private const MAKS_KOLOM = 20;

    private const MAKS_NAMA_KOLOM = 50;

    /** Nama kolom bawaan, supaya kolom baru tidak kembar. */
    private const NAMA_BAWAAN = ['ip', 'username', 'password', 'port', 'ssh', 'telnet', 'keterangan'];

    public function index(): View
    {
        $kolom = AksesPerangkat::KOLOM;
        $data = $tambahan = array_fill_keys(array_keys($kolom), []);
        foreach (AksesKolom::orderBy('id')->get() as $k) {
            $kolom[$k->jenis][] = $k->kunci();
            $tambahan[$k->jenis][$k->kunci()] = $k->nama;
        }
        foreach (AksesPerangkat::orderBy('id')->get() as $r) {
            $data[$r->jenis][] = [
                'id' => $r->id,
                'ip' => (string) $r->ip,
                'username' => (string) $r->username,
                'port' => (string) $r->port,
                'port_telnet' => (string) $r->port_telnet,
                'keterangan' => (string) $r->keterangan,
                'ada' => $r->password !== null,
            ] + array_intersect_key($r->tambahan ?? [], $tambahan[$r->jenis]);
        }

        return view('akses-perangkat', ['data' => $data, 'kolom' => $kolom, 'tambahan' => array_map(fn (array $t) => (object) $t, $tambahan)]);
    }

    /** Password satu sheet: {id: password}; null bila tidak bisa dibuka. */
    public function password(Request $request): JsonResponse
    {
        $jenis = $this->jenis($this->kiriman($request));
        if ($jenis === null) {
            return $this->tidakDikenali();
        }
        $password = AksesPerangkat::where('jenis', $jenis)->whereNotNull('password')->get()
            ->mapWithKeys(fn (AksesPerangkat $r) => [$r->id => $r->bukaPassword()])->all();

        return response()->json(['ok' => true, 'password' => (object) $password])->header('Cache-Control', 'no-store');
    }

    /** Simpan semua baris yang berubah di satu sheet. Satu saja salah = tidak ada yang disimpan. */
    public function simpan(Request $request): JsonResponse
    {
        $kirim = $this->kiriman($request);
        $jenis = $this->jenis($kirim);
        $baris = $kirim['baris'] ?? null;
        if ($jenis === null || ! is_array($baris) || $baris === [] || array_filter($baris, fn ($b) => ! is_array($b))) {
            return $this->tidakDikenali();
        }
        if (count($baris) > self::MAKS_BARIS) {
            return $this->gagal(__('Maksimal :n baris sekali simpan.', ['n' => self::MAKS_BARIS]));
        }

        $buatan = AksesKolom::where('jenis', $jenis)->get()->map->kunci()->all();
        $kolom = [...AksesPerangkat::KOLOM[$jenis], ...$buatan];
        $baris = array_values($baris);
        $id = fn (array $b): int => is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
        $lama = AksesPerangkat::where('jenis', $jenis)->whereIn('id', array_filter(array_map($id, $baris)))->get()->keyBy('id');

        $siap = $salah = [];
        foreach ($baris as $i => $b) {
            $nomor = $id($b);
            if ($nomor && ! $lama->has($nomor)) {
                $salah[] = ['i' => $i, 'kolom' => $kolom[0], 'pesan' => __('Baris ini sudah dihapus akun lain. Muat ulang halaman.')];

                continue;
            }
            if (preg_grep('/^k\d+$/', array_diff(array_map('strval', array_keys($b)), $kolom))) {
                return $this->gagal(__('Ada kolom yang sudah dihapus akun lain. Muat ulang halaman.'));
            }
            $isi = [];
            foreach ($kolom as $k) {
                if (isset($b[$k]) && is_scalar($b[$k])) {
                    // Spasi di password bisa jadi bagian dari password-nya.
                    $isi[$k] = $k === 'password' ? (string) $b[$k] : trim((string) $b[$k]);
                }
            }
            foreach ($this->periksa($jenis, $isi, $isi + ($lama->get($nomor)?->getAttributes() ?? [])) as $k => $pesan) {
                $salah[] = ['i' => $i, 'kolom' => $k, 'pesan' => $pesan];
            }
            $siap[] = [$nomor, $isi];
        }
        if ($salah) {
            return response()->json(['ok' => false, 'pesan' => $salah[0]['pesan'], 'salah' => $salah]);
        }

        $hasil = DB::transaction(fn () => array_map(function (array $s) use ($jenis, $buatan): int {
            [$nomor, $isi] = $s;
            foreach ($isi as $k => $v) {
                $isi[$k] = $v === '' ? null : ($k === 'password' ? Crypt::encryptString($v) : $v);
            }
            $tambahan = array_intersect_key($isi, array_flip($buatan));
            $isi = array_diff_key($isi, $tambahan) + ['jenis' => $jenis];
            // Dikunci dan dibaca ulang supaya isian akun lain di kolom buatan yang berbeda tidak tertimpa.
            $baris = $nomor ? AksesPerangkat::lockForUpdate()->findOrFail($nomor) : new AksesPerangkat;
            if ($tambahan) {
                $isi['tambahan'] = array_filter($tambahan + ($baris->tambahan ?? []), fn ($v) => $v !== null) ?: null;
            }
            $baris->fill($isi)->save();

            return $baris->id;
        }, $siap));

        return response()->json(['ok' => true, 'id' => $hasil, 'pesan' => __(':n data berhasil disimpan.', ['n' => count($hasil)])]);
    }

    public function hapus(Request $request): JsonResponse
    {
        $id = $this->kiriman($request)['id'] ?? null;
        if (! is_int($id) || $id < 1) {
            return $this->tidakDikenali();
        }
        AksesPerangkat::whereKey($id)->delete();

        return response()->json(['ok' => true, 'pesan' => __('Data berhasil dihapus.')]);
    }

    /** Tambah kolom, atau ganti namanya bila ada id. */
    public function simpanKolom(Request $request): JsonResponse
    {
        $kirim = $this->kiriman($request);
        $jenis = $this->jenis($kirim);
        $nama = is_string($kirim['nama'] ?? null) ? trim($kirim['nama']) : '';
        $id = $kirim['id'] ?? 0;
        if ($jenis === null || ! is_int($id)) {
            return $this->tidakDikenali();
        }
        $semua = AksesKolom::where('jenis', $jenis)->get();
        $kolom = $id ? $semua->find($id) : new AksesKolom(['jenis' => $jenis]);
        if ($kolom === null) {
            return $this->gagal(__('Ada kolom yang sudah dihapus akun lain. Muat ulang halaman.'));
        }
        if ($nama === '') {
            return $this->gagal(__('Nama kolom wajib diisi.'));
        }
        if (mb_strlen($nama) > self::MAKS_NAMA_KOLOM) {
            return $this->gagal(__('Maksimal :n huruf.', ['n' => self::MAKS_NAMA_KOLOM]));
        }
        if (in_array(mb_strtolower($nama), self::NAMA_BAWAAN, true)
            || $semua->contains(fn (AksesKolom $k) => $k->id !== $id && mb_strtolower($k->nama) === mb_strtolower($nama))) {
            return $this->gagal(__('Kolom ":nama" sudah ada di sheet ini.', ['nama' => $nama]));
        }
        if (! $id && $semua->count() >= self::MAKS_KOLOM) {
            return $this->gagal(__('Maksimal :n kolom tambahan per sheet.', ['n' => self::MAKS_KOLOM]));
        }
        $kolom->fill(['nama' => $nama])->save();

        return response()->json(['ok' => true, 'kunci' => $kolom->kunci(), 'nama' => $nama, 'pesan' => $id ? __('Nama kolom berhasil diubah.') : __('Kolom berhasil ditambahkan.')]);
    }

    /** Hapus kolom buatan beserta isinya di semua baris. */
    public function hapusKolom(Request $request): JsonResponse
    {
        $id = $this->kiriman($request)['id'] ?? null;
        if (! is_int($id) || $id < 1) {
            return $this->tidakDikenali();
        }
        DB::transaction(function () use ($id) {
            $kolom = AksesKolom::find($id);
            if ($kolom === null) {
                return;
            }
            foreach (AksesPerangkat::where('jenis', $kolom->jenis)->whereNotNull('tambahan')->lockForUpdate()->get() as $r) {
                $r->update(['tambahan' => array_diff_key($r->tambahan, [$kolom->kunci() => 1]) ?: null]);
            }
            $kolom->delete();
        });

        return response()->json(['ok' => true, 'pesan' => __('Kolom berhasil dihapus.')]);
    }

    /**
     * @param  array<string, string>  $isi  kolom yang dikirim
     * @param  array<string, mixed>  $utuh  isi baris setelah disimpan
     * @return array<string, string> kolom => pesan salah
     */
    private function periksa(string $jenis, array $isi, array $utuh): array
    {
        $salah = [];
        if ($jenis === 'cloud') {
            if ((string) ($utuh['username'] ?? '') === '') {
                $salah['username'] = __('Username wajib diisi.');
            }
        } elseif ((string) ($utuh['ip'] ?? '') === '') {
            $salah['ip'] = __('IP wajib diisi.');
        }

        foreach ($isi as $k => $v) {
            $maks = self::MAKS_HURUF[$k] ?? 255;
            if (mb_strlen($v) > $maks) {
                $salah[$k] = __('Maksimal :n huruf.', ['n' => $maks]);
            } elseif ($v === '') {
                continue;
            } elseif ($k === 'ip' && ! filter_var($v, FILTER_VALIDATE_IP)
                && (preg_match('/^[\d.]+$/', $v) || ! filter_var($v, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
                $salah[$k] = __('IP ":ip" tidak valid. Port diisi di kolom Port.', ['ip' => $v]);
            } elseif (in_array($k, ['port', 'port_telnet'], true) && (! ctype_digit($v) || (int) $v < 1 || (int) $v > 65535)) {
                $salah[$k] = __('Port harus angka 1 sampai 65535.');
            }
        }

        return $salah;
    }

    /** Dibaca langsung dari badan permintaan: middleware Laravel memotong spasi di awal dan akhir, termasuk milik password. */
    private function kiriman(Request $request): array
    {
        $isi = json_decode($request->getContent(), true);

        return is_array($isi) ? $isi : [];
    }

    private function jenis(array $kirim): ?string
    {
        $j = $kirim['jenis'] ?? null;

        return is_string($j) && isset(AksesPerangkat::KOLOM[$j]) ? $j : null;
    }

    private function tidakDikenali(): JsonResponse
    {
        return $this->gagal(__('Permintaan tidak dikenali. Muat ulang halaman.'));
    }

    private function gagal(string $pesan): JsonResponse
    {
        return response()->json(['ok' => false, 'pesan' => $pesan]);
    }
}
