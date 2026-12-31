<?php

namespace App\Http\Controllers;

use App\Models\DataToko;
use App\Services\Toko\EksporToko;
use App\Services\Toko\ImporToko;
use App\Services\Toko\TitikLokasi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Halaman Data Toko; tiap toko tinggal menyebutkan model, rute, dan judulnya (AlfamidiController). Fiturnya sama dengan portal dev.jwi.id. */
abstract class DataTokoController extends Controller
{
    /** @var class-string<DataToko> */
    protected const MODEL = DataToko::class;

    protected const RUTE = '';

    protected const JUDUL = '';

    private const BERKAS = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    public function index(): View
    {
        $dok = DataToko::kolomDok();

        return view('toko.index', $this->umum() + [
            // Urut sesuai file impornya, baris pertama sampai terakhir.
            'baris' => static::MODEL::orderBy('id')->get()->map(function (DataToko $t) use ($dok) {
                $b = $t->only(['id', 'kategori', ...array_keys(DataToko::UMUM), ...array_keys(DataToko::ISIAN)]);
                foreach ($dok as $k) {
                    if ($t::berkas($b[$k])) {
                        $b[$k] = ['url' => route(static::RUTE.'.berkas', [$t->id, $k]), 'jenis' => pathinfo($b[$k], PATHINFO_EXTENSION)];
                    }
                }

                return array_filter($b, fn ($v) => $v !== null && $v !== '') + ['titik' => $t->teksTitik(), 'dibuat' => $t->created_at?->timezone('Asia/Jakarta')->translatedFormat('j F Y H:i')];
            }),
        ]);
    }

    public function tambah(string $bagian): View
    {
        return view('toko.form', $this->umum() + ['bagian' => $bagian, 'toko' => null]);
    }

    public function ubah(int $id): View
    {
        $toko = static::MODEL::findOrFail($id);

        return view('toko.form', $this->umum() + ['bagian' => $toko->kategori, 'toko' => $toko]);
    }

    public function simpan(Request $request, ?int $id = null): RedirectResponse
    {
        $lama = $id ? static::MODEL::findOrFail($id) : null;
        $bagian = $lama->kategori ?? $request->validate(['kategori' => ['required', Rule::in(array_keys(DataToko::BAGIAN))]])['kategori'];
        $kolom = DataToko::kolomIsian($bagian);
        $isi = $request->validate(...$this->aturan($bagian, $lama));

        [$lat, $lng] = TitikLokasi::dariAngka($isi['titik']);
        $data = array_intersect_key($isi, DataToko::UMUM) + ['latitude' => $lat, 'longitude' => $lng];
        $baru = $buang = [];
        foreach ($kolom as $k) {
            $jenis = DataToko::ISIAN[$k][1];
            if ($jenis !== 'dok') {
                $data[$k] = $isi[$k] ?? ($jenis === 'area' ? '' : null);

                continue;
            }
            $asal = $lama?->$k;
            if ($isi['mode_'.$k] === 'link') {
                $data[$k] = $isi['link_'.$k] ?? null;
            } elseif ($berkas = $request->file($k)) {
                $data[$k] = $berkas->storeAs(static::MODEL::FOLDER, Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
                abort_unless($data[$k], 500, __('Dokumen gagal disimpan.'));
                $baru[] = $data[$k];
            } else {
                $data[$k] = $request->boolean('hapus_'.$k) ? null : $asal;
            }
            if ($data[$k] !== $asal && static::MODEL::berkas($asal)) {
                $buang[] = $asal;
            }
        }

        try {
            $lama ? $lama->update($data) : static::MODEL::create(['kategori' => $bagian] + $data);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($baru);
            throw $e;
        }
        Storage::disk('local')->delete($buang);

        return to_route(static::RUTE)->with('sukses', __($lama ? 'Data :a berhasil diperbarui.' : 'Data :a berhasil ditambahkan.', ['a' => DataToko::BAGIAN[$bagian]['nama']]));
    }

    public function hapus(int $id): RedirectResponse
    {
        $toko = static::MODEL::findOrFail($id);
        $toko->delete();
        Storage::disk('local')->delete($toko->semuaBerkas());

        return to_route(static::RUTE)->with('sukses', __('Data :a berhasil dihapus.', ['a' => DataToko::BAGIAN[$toko->kategori]['nama']]));
    }

    /** Foto dan PDF dibuka di tab baru, Word diunduh. */
    public function berkas(int $id, string $kolom): Response
    {
        $toko = static::MODEL::findOrFail($id);
        abort_unless(in_array($kolom, DataToko::kolomDok(), true) && $toko::berkas($toko->$kolom) && Storage::disk('local')->exists($toko->$kolom), 404);
        $jenis = pathinfo($toko->$kolom, PATHINFO_EXTENSION);

        return Storage::disk('local')->response($toko->$kolom, Str::slug($toko->kode_toko.' '.DataToko::ISIAN[$kolom][0]).'.'.$jenis, [
            'Content-Type' => self::BERKAS[$jenis] ?? 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ], isset(self::BERKAS[$jenis]) ? 'inline' : 'attachment');
    }

    /** Semua baris file masuk ke satu koneksi dan satu perusahaan. mode ganti = data lama keduanya dihapus dulu. */
    public function impor(Request $request): JsonResponse
    {
        $isi = $request->validate([
            'file' => ['bail', 'required', 'file', 'extensions:xlsx,xls', 'max:5120'],
            'kategori' => ['required', Rule::in(array_keys(DataToko::BAGIAN))],
            'perusahaan' => ['required', Rule::in(DataToko::PERUSAHAAN)],
            'mode' => ['required', 'in:ganti,tambah'],
        ], [
            'file.required' => __('Pilih file Excel terlebih dahulu.'), 'file.uploaded' => __('File gagal diunggah.'), 'file.extensions' => __('File harus berformat Excel (.xlsx / .xls).'),
            'file.max' => __('Ukuran file maksimal 5 MB.'), 'perusahaan.*' => __('Pilih perusahaan untuk data di file ini.'),
        ]);
        set_time_limit(120);
        try {
            [$data, $lewat] = ImporToko::baca($isi['file']->getRealPath(), static::MODEL);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $tetap = ['kategori' => $isi['kategori'], 'perusahaan' => $isi['perusahaan']];
        $ganti = $isi['mode'] === 'ganti';
        $kunci = fn ($kode, $tanggal) => mb_strtolower($kode).'|'.substr((string) $tanggal, 0, 10);
        [$baru, $buang] = DB::transaction(function () use ($data, $tetap, $ganti, $kunci) {
            $lama = static::MODEL::where($tetap)->lockForUpdate()->get();
            $buang = $ganti ? $lama->flatMap->semuaBerkas()->all() : [];
            if ($ganti) {
                static::MODEL::where($tetap)->delete();
            }
            // Toko yang diisi lebih dari sekali di file tetap masuk semua; yang dilewati hanya yang sudah ada di tabel.
            $ada = $ganti ? [] : $lama->mapWithKeys(fn (DataToko $t) => [$kunci($t->kode_toko, $t->tanggal) => true])->all();
            $kini = now()->format('Y-m-d H:i:s');
            $baru = collect($data)->reject(fn (array $d) => isset($ada[$kunci($d['kode_toko'], $d['tanggal'])]))
                ->map(fn (array $d) => $tetap + $d + ['created_at' => $kini, 'updated_at' => $kini])->values();
            $baru->chunk(200)->each(fn ($b) => static::MODEL::insert($b->values()->all()));

            return [$baru, $buang];
        });
        Storage::disk('local')->delete($buang);

        $pesan = [__(':n data :a :b berhasil diimport.', ['n' => $baru->count(), 'a' => DataToko::BAGIAN[$isi['kategori']]['nama'], 'b' => $isi['perusahaan']])];
        if ($n = count($data) - $baru->count()) {
            $pesan[] = __(':n dilewati karena kode toko dan tanggalnya sudah ada.', ['n' => $n]);
        }
        if ($n = $baru->whereNull('latitude')->count()) {
            $pesan[] = __(':n belum punya titik koordinat, lengkapi lewat Ubah.', ['n' => $n]);
        }
        $request->session()->flash('sukses', implode(' ', $pesan));

        return response()->json(['masuk' => $baru->count(), 'dilewati' => $lewat]);
    }

    /** Excel berisi baris yang sedang tersaring, urut seperti di tabel. */
    public function ekspor(Request $request): Response
    {
        $ids = collect(explode(',', $request->validate(['ids' => ['required', 'string', 'regex:/^\d+(,\d+)*$/']])['ids']))->map(fn (string $id) => (int) $id)->unique();
        $semua = $ids->chunk(500)->flatMap(fn ($b) => static::MODEL::whereKey($b->values()->all())->get())->keyBy('id');
        $baris = $ids->map(fn (int $id) => $semua->get($id))->filter();
        if ($baris->isEmpty()) {
            return to_route(static::RUTE)->with('gagal', __('Tidak ada data yang bisa diexport.'));
        }
        set_time_limit(120);
        $buku = EksporToko::buat($baris, __(static::JUDUL), fn (DataToko $t, string $k) => route(static::RUTE.'.berkas', [$t->id, $k]));

        return response()->streamDownload(fn () => (new Xlsx($buku))->save('php://output'), __(static::JUDUL).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function umum(): array
    {
        return ['rute' => static::RUTE, 'judul' => __(static::JUDUL), 'namaToko' => static::MODEL::TOKO];
    }

    /** @return array{array, array, array} aturan, pesan, dan nama isian */
    private function aturan(string $bagian, ?DataToko $lama): array
    {
        $aturan = [
            'nama_pengisi' => ['required', 'string', 'max:100'],
            // Perusahaan lama yang sudah tidak ada di pilihan tetap boleh saat datanya diubah.
            'perusahaan' => ['required', Rule::in(array_filter([...DataToko::PERUSAHAAN, $lama?->perusahaan]))],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'toko' => ['required', Rule::in([static::MODEL::TOKO])],
            'branch' => ['required', 'string', 'max:100'],
            'kode_toko' => ['required', 'string', 'max:50'],
            'nama_toko' => ['required', 'string', 'max:150'],
            'titik' => ['bail', 'required', 'string', function (string $a, mixed $v, Closure $gagal) {
                TitikLokasi::dariAngka($v) ?? $gagal(__('Titik Koordinat harus berupa angka latitude, longitude di wilayah Indonesia.'));
            }],
        ];
        $pesan = [];
        $nama = array_map(__(...), DataToko::UMUM) + ['titik' => __('Titik Koordinat')];
        foreach (DataToko::kolomIsian($bagian) as $k) {
            [$judul, $jenis, $maks] = DataToko::ISIAN[$k];
            $nama[$k] = $nama['link_'.$k] = __($judul);
            if ($jenis !== 'dok') {
                $aturan[$k] = [in_array($k, DataToko::BAGIAN[$bagian]['wajib'], true) ? 'required' : 'nullable', 'string', "max:{$maks}"];

                continue;
            }
            $aturan['mode_'.$k] = ['required', 'in:link,file'];
            $aturan['link_'.$k] = ['nullable', 'string', "max:{$maks}", 'not_regex:~^uploads/~i'];
            $aturan[$k] = ['nullable', 'file', 'extensions:jpg,jpeg,png,doc,docx,pdf', 'mimes:jpg,jpeg,png,doc,docx,pdf', 'max:5120'];
            $a = ['a' => __($judul)];
            $pesan += [
                "link_{$k}.not_regex" => __(':a tidak valid.', $a), "{$k}.uploaded" => __(':a gagal diunggah.', $a), "{$k}.max" => __(':a maksimal berukuran 5 MB.', $a),
                "{$k}.extensions" => $format = __(':a harus berformat JPG, PNG, Word (DOC/DOCX), atau PDF.', $a), "{$k}.mimes" => $format,
            ];
        }

        return [$aturan, $pesan, $nama];
    }
}
