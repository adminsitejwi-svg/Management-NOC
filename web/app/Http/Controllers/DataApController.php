<?php

namespace App\Http\Controllers;

use App\Models\DataAp;
use App\Services\Toko\ImporAp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Data Toko > Data AP. */
class DataApController extends Controller
{
    private const FOTO = ['foto_kondisi', 'foto_sn'];

    public function index(): View
    {
        $toko = DataAp::daftarToko();

        return view('toko.ap', ['baris' => DataAp::orderBy('id')->get()->map(function (DataAp $a) use ($toko) {
            $b = $a->only(['id', ...array_keys(DataAp::KOLOM), 'link_kondisi', 'link_sn', 'port']);
            foreach (self::FOTO as $k) {
                $b[$k] = $a->$k ? route('data-ap.berkas', [$a->id, $k]) : null;
            }
            // Nama yang kosong diambil dari Data Toko, begitu tokonya ada di sana.
            $b['nama_toko'] = $a->nama_toko ?: ($toko[$a->toko][$a->kode_toko] ?? '');

            return $b;
        })]);
    }

    public function tambah(): View
    {
        return $this->form(new DataAp);
    }

    public function ubah(int $id): View
    {
        return $this->form(DataAp::findOrFail($id));
    }

    public function simpan(Request $request, ?int $id = null): RedirectResponse
    {
        $ap = $id ? DataAp::findOrFail($id) : new DataAp;
        $foto = ['nullable', 'file', 'extensions:jpg,jpeg,png', 'mimes:jpg,jpeg,png', 'max:5120'];
        $link = ['nullable', 'string', 'url:http,https', 'max:500'];
        $format = __(':attribute harus berupa foto JPG atau PNG.');
        $isi = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'nama_support' => ['required', 'string', 'max:100'],
            'toko' => ['required', Rule::in(array_keys(DataAp::TOKO))],
            'kode_toko' => ['required', 'string', 'max:50'],
            'nama_toko' => ['required', 'string', 'max:150'],
            'merk' => ['required', 'string', 'max:100'],
            'sn_ap' => ['required', 'string', 'max:100'],
            'foto_kondisi' => $foto, 'link_kondisi' => $link, 'foto_sn' => $foto, 'link_sn' => $link,
            'ip' => ['nullable', 'required_with:port', 'ipv4'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'status_remote' => ['nullable', Rule::in(DataAp::STATUS)],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ], [
            'extensions' => $format, 'mimes' => $format, 'uploaded' => __(':attribute gagal diunggah.'), 'foto_kondisi.max' => $besar = __(':attribute maksimal berukuran 5 MB.'), 'foto_sn.max' => $besar,
            'url' => __(':attribute harus berupa link yang diawali http:// atau https://.'), 'ipv4' => __('IP harus berupa alamat IP, angka port diisi di kolom Port.'), 'ip.required_with' => __('IP wajib diisi bila port diisi.'),
        ], array_map(__(...), DataAp::KOLOM) + ['link_kondisi' => __('Link Foto Kondisi AP'), 'link_sn' => __('Link Foto SN AP'), 'port' => 'Port']);

        $isi['kode_toko'] = mb_strtoupper($isi['kode_toko']);
        foreach (['whitelist_edc', 'whitelist_pdt'] as $k) {
            $isi[$k] = $request->boolean($k);
        }
        $baru = $buang = [];
        foreach (self::FOTO as $k) {
            unset($isi[$k]);
            if ($berkas = $request->file($k)) {
                $isi[$k] = $berkas->storeAs(DataAp::FOLDER, Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
                abort_unless($isi[$k], 500, __('Dokumen gagal disimpan.'));
                $baru[] = $isi[$k];
            } elseif ($request->boolean('hapus_'.$k)) {
                $isi[$k] = null;
            }
            if (array_key_exists($k, $isi) && $ap->$k) {
                $buang[] = $ap->$k;
            }
        }
        try {
            $ap->fill($isi)->save();
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($baru);
            throw $e;
        }
        Storage::disk('local')->delete($buang);

        return to_route('data-ap')->with('sukses', __($id ? 'Data :a berhasil diperbarui.' : 'Data :a berhasil ditambahkan.', ['a' => 'AP']));
    }

    /** Ceklis whitelist langsung dari tabel. */
    public function whitelist(Request $request, int $id): JsonResponse
    {
        $isi = $request->validate(['kolom' => ['required', 'in:whitelist_edc,whitelist_pdt'], 'nilai' => ['required', 'boolean']]);
        DataAp::findOrFail($id)->update([$isi['kolom'] => $isi['nilai']]);

        return response()->json(['ok' => true]);
    }

    public function hapus(int $id): RedirectResponse
    {
        $ap = DataAp::findOrFail($id);
        $ap->delete();
        Storage::disk('local')->delete(array_filter($ap->only(self::FOTO)));

        return to_route('data-ap')->with('sukses', __('Data :a berhasil dihapus.', ['a' => 'AP']));
    }

    public function berkas(int $id, string $kolom): Response
    {
        $ap = DataAp::findOrFail($id);
        abort_unless($ap->$kolom && Storage::disk('local')->exists($ap->$kolom), 404);
        $jenis = pathinfo($ap->$kolom, PATHINFO_EXTENSION);

        return Storage::disk('local')->response($ap->$kolom, Str::slug($ap->kode_toko.' '.DataAp::KOLOM[$kolom]).'.'.$jenis, [
            'Content-Type' => $jenis === 'png' ? 'image/png' : 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Hanya menambah: AP yang toko, kode, dan SN-nya sudah ada dilewati, jadi file yang sama aman diimport ulang. */
    public function impor(Request $request): JsonResponse
    {
        $isi = $request->validate([
            'file' => ['bail', 'required', 'file', 'extensions:xlsx,xls', 'max:5120'],
            'toko' => ['required', Rule::in(array_keys(DataAp::TOKO))],
        ], [
            'file.required' => __('Pilih file Excel terlebih dahulu.'), 'file.uploaded' => __('File gagal diunggah.'),
            'file.extensions' => __('File harus berformat Excel (.xlsx / .xls).'), 'file.max' => __('Ukuran file maksimal 5 MB.'),
        ]);
        set_time_limit(120);
        try {
            [$data, $lewat] = ImporAp::baca($isi['file']->getRealPath(), $isi['toko']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $masuk = self::masukkan($data);
        $pesan = __(':n data AP berhasil diimport.', ['n' => $masuk]);
        if ($n = count($data) - $masuk) {
            $pesan .= ' '.__(':n dilewati karena kode toko dan SN-nya sudah ada.', ['n' => $n]);
        }
        $request->session()->flash('sukses', $pesan);

        return response()->json(['masuk' => $masuk, 'dilewati' => $lewat]);
    }

    /** @param  list<array<string, mixed>>  $data  dari ImporAp::baca */
    public static function masukkan(array $data): int
    {
        $kunci = fn ($a) => mb_strtolower($a['toko'].'|'.$a['kode_toko'].'|'.$a['sn_ap']);

        return DB::transaction(function () use ($data, $kunci) {
            $ada = DataAp::lockForUpdate()->get(['toko', 'kode_toko', 'sn_ap'])->mapWithKeys(fn (DataAp $a) => [$kunci($a) => true]);
            $baru = collect($data)->unique($kunci)->reject(fn (array $d) => isset($ada[$kunci($d)]))->map(fn (array $d) => $d + ['created_at' => now(), 'updated_at' => now()]);
            $baru->chunk(200)->each(fn ($b) => DataAp::insert($b->values()->all()));

            return $baru->count();
        });
    }

    private function form(DataAp $ap): View
    {
        return view('toko.ap-form', ['ap' => $ap, 'daftar' => DataAp::daftarToko(), 'merk' => DataAp::distinct()->orderBy('merk')->pluck('merk')
            ->concat(DataAp::MERK)->map(trim(...))->unique(fn (string $m) => mb_strtolower($m))->values()]);
    }
}
