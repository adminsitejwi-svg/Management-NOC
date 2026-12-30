<?php

namespace App\Http\Controllers;

use App\Models\Sop;
use App\Models\SopLangkah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prosedur Operasional Standar, disusun seperti buku: judul buku, sub judul, judul SOP, lalu rangkaian langkahnya.
 * Draft hanya terlihat pembuatnya. Yang sudah selesai terlihat semua akun yang boleh membuka halaman ini,
 * tetapi hanya pembuatnya yang bisa mengubah dan menghapus.
 * Modul Pembelajaran (ModulController) memakai cara kerja yang sama dengan tabel, tampilan, dan kata-katanya sendiri.
 */
class SopController extends Controller
{
    private const MAKS_LANGKAH = 100;

    /** @var class-string<Sop> */
    protected const MODEL = Sop::class;

    /** Awalan nama rute, folder tampilan, dan folder gambarnya. */
    protected const RUTE = 'sop';

    protected const MAKS_ISI = 10000;

    /** Pengganti kalimat SOP: kalimat asal => kalimat pengganti. */
    protected const KATA = [];

    public function index(Request $request): View
    {
        $dokumen = $this->terlihat($request)->with(['langkah', 'pembuat'])->latest('updated_at')->latest('id')->get();

        return view(static::RUTE.'.index', ['dokumen' => $dokumen, 'rak' => (static::MODEL)::susun($dokumen)]);
    }

    /** ?judul= kosong: kumpulan SOP yang tidak diberi judul buku. */
    public function buku(Request $request): View
    {
        $judul = mb_strtolower($this->teksAlamat($request, 'judul'));
        $buku = (static::MODEL)::susun($this->terlihat($request)->with(['langkah', 'pembuat'])->get())
            ->first(fn (array $b) => mb_strtolower($b['judul'] ?? '') === $judul);
        abort_if($buku === null, 404);

        return view(static::RUTE.'.buku', ['buku' => $buku]);
    }

    public function lihat(Request $request, int $sop): View|RedirectResponse
    {
        return view('sop.lihat', ['sop' => $this->terlihat($request)->with(['langkah', 'pembuat'])->findOrFail($sop)]);
    }

    public function form(Request $request, ?int $sop = null): View
    {
        return view(static::RUTE.'.form', [
            'sop' => $sop === null ? null : $this->milikku($request, $sop)->load('langkah'),
            'rak' => (static::MODEL)::susun($this->terlihat($request)->get()),
            'awal' => ['buku' => $this->teksAlamat($request, 'buku'), 'bab' => $this->teksAlamat($request, 'bab')],
        ]);
    }

    /** Gambarnya menyusul satu per satu lewat unggah(), supaya jumlahnya tidak terbentur batas unggahan PHP. */
    public function simpan(Request $request, ?int $sop = null): JsonResponse
    {
        $selesai = $request->boolean('selesai');
        $isi = Validator::make($request->all(), [
            'judul' => [$selesai ? 'required' : 'nullable', 'string', 'max:200'],
            'buku' => 'nullable|string|max:150',
            'bab' => 'nullable|string|max:150',
            'keterangan' => 'nullable|string|max:5000',
            'langkah' => [$selesai ? 'required' : 'present', 'array', 'max:'.self::MAKS_LANGKAH],
            'langkah.*' => 'array',
            'langkah.*.id' => 'nullable|integer',
            'langkah.*.judul' => 'nullable|string|max:200',
            'langkah.*.isi' => 'nullable|string|max:'.static::MAKS_ISI,
            'langkah.*.hapus_gambar' => 'boolean',
        ], [
            'judul.required' => $this->kata('Judul SOP wajib diisi.'), 'langkah.required' => $this->kata('Isi minimal satu langkah.'),
            'langkah.max' => $this->kata('Maksimal :max langkah.'), 'max.string' => __('Maksimal :max karakter.'),
        ])->validate();
        $dokumen = $sop === null ? new (static::MODEL)(['user_id' => $request->user()->id]) : $this->milikku($request, $sop);

        $langkah = DB::transaction(function () use ($dokumen, $isi, $selesai) {
            $dokumen->fill([
                'judul' => $isi['judul'] ?? __('Tanpa judul'),
                'buku' => isset($isi['buku']) ? Str::squish($isi['buku']) : null,
                'bab' => isset($isi['bab']) ? Str::squish($isi['bab']) : null,
                'keterangan' => $isi['keterangan'] ?? null,
                'selesai_pada' => $selesai ? ($dokumen->selesai_pada ?? now()) : null,
            ])->save();
            $lama = $dokumen->langkah()->get()->keyBy('id');
            $buang = [];
            $id = [];
            ksort($isi['langkah']); // validate() menyusun ulang barisnya menurut isian yang terisi
            foreach (array_values($isi['langkah']) as $i => $b) {
                $l = $lama->pull($b['id'] ?? 0) ?? $dokumen->langkah()->make();
                if (($b['hapus_gambar'] ?? false) && $l->gambar !== null) {
                    $buang[] = $l->gambar;
                    $l->gambar = null;
                }
                $l->fill(['judul' => $b['judul'] ?? null, 'isi' => $b['isi'] ?? null, 'urutan' => $i])->save();
                $id[] = $l->id;
            }
            $dokumen->langkah()->whereKey($lama->modelKeys())->delete();
            $dokumen->touch();
            $this->buang([...$buang, ...$lama->pluck('gambar')]);

            return $id;
        });
        $request->session()->flash('sukses', $this->kata($selesai ? ':x sudah selesai dan masuk ke bukunya.' : 'Draft :x tersimpan.', ['x' => $dokumen->judul]));

        return response()->json([
            'id' => $dokumen->id, 'langkah' => $langkah, 'simpan' => route(static::RUTE.'.ubah', $dokumen->id), 'edit' => route(static::RUTE.'.edit', $dokumen->id), 'lihat' => $dokumen->alamat(),
        ]);
    }

    /** Tata letak Daftar dan Kanban: langkah baru di urutan terakhir. */
    public function tambahLangkah(Request $request, int $sop): JsonResponse
    {
        $dokumen = $this->milikku($request, $sop);
        $isi = Validator::make($request->all(), ['judul' => 'required|string|max:200'], ['required' => __('Isian ini wajib diisi.'), 'max.string' => __('Maksimal :max karakter.')])->validate();
        $this->batasi($dokumen->langkah()->count() + 1);
        $dokumen->langkah()->create($isi + ['urutan' => ($dokumen->langkah()->max('urutan') ?? -1) + 1]);
        $dokumen->touch();

        return response()->json(['ok' => true]);
    }

    /** Langkah yang diseret: diurutkan ulang, atau dipindah dari SOP sendiri yang lain. $sop = tujuannya. */
    public function urut(Request $request, int $sop): JsonResponse
    {
        $tujuan = $this->milikku($request, $sop);
        $isi = Validator::make($request->all(), ['langkah' => 'required|integer', 'urutan' => 'required|array|max:1000', 'urutan.*' => 'integer'])->validate();
        $induk = $tujuan->langkah()->getForeignKeyName();
        $l = $tujuan->langkah()->getRelated()->newQuery()->findOrFail($isi['langkah']);
        $asal = $this->milikku($request, $l->$induk);
        if ($asal->id !== $tujuan->id) {
            $this->batasi($tujuan->langkah()->count() + 1);
            abort_if($asal->selesai_pada !== null && $asal->langkah()->count() === 1, response()->json(['message' => $this->kata('SOP yang sudah selesai harus punya minimal satu langkah.')], 422));
        }
        DB::transaction(function () use ($tujuan, $asal, $l, $isi, $induk) {
            $l->update([$induk => $tujuan->id]);
            // Langkah yang tidak disebut (baru ditambah di tab lain) tetap ada, di urutan terakhir.
            $letak = array_flip(array_map(intval(...), $isi['urutan']));
            $tujuan->langkah()->get()->sortBy(fn (SopLangkah $x) => $letak[$x->id] ?? PHP_INT_MAX)->values()->each(fn (SopLangkah $x, int $i) => $x->update(['urutan' => $i]));
            $tujuan->touch();
            $asal->touch();
        });

        return response()->json(['ok' => true]);
    }

    public function unggah(Request $request, int $sop, int $langkah): JsonResponse
    {
        $request->session()->keep('sukses'); // pesan dari simpan() baru tampil sesudah semua gambar terunggah
        $l = $this->milikku($request, $sop)->langkah()->findOrFail($langkah);
        $jenis = __('Gambar harus JPG, PNG, atau WEBP.');
        Validator::make($request->all(), ['gambar' => ['bail', 'required', 'file', 'max:5120', 'extensions:jpg,jpeg,png,webp', 'mimes:jpg,png,webp']], [
            'gambar.max' => __('Gambar maksimal 5 MB.'), 'gambar.extensions' => $jenis, 'gambar.mimes' => $jenis,
            'gambar.required' => __('Gambar gagal diunggah.'), 'gambar.uploaded' => __('Gambar gagal diunggah.'),
        ])->validate();
        $f = $request->file('gambar');
        $simpan = $f->storeAs(static::RUTE, Str::lower(Str::ulid()).'.'.Str::lower($f->getClientOriginalExtension()), 'local');
        abort_unless($simpan, 500);
        $lama = $l->gambar;
        $l->update(['gambar' => $simpan]);
        $this->buang([$lama]);

        return response()->json(['url' => $l->alamatGambar()]);
    }

    public function gambar(Request $request, int $sop, int $langkah): Response
    {
        $l = $this->terlihat($request)->findOrFail($sop)->langkah()->findOrFail($langkah);
        abort_unless($l->gambar !== null && Storage::disk('local')->exists($l->gambar), 404);

        return Storage::disk('local')->response($l->gambar, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function hapus(Request $request, int $sop): RedirectResponse
    {
        $dokumen = $this->milikku($request, $sop);
        $this->buang($dokumen->langkah()->pluck('gambar')->all());
        $dokumen->delete();

        // Tetap di bukunya selama masih ada SOP lain di situ.
        $sisa = $dokumen->buku !== null && $this->terlihat($request)->pluck('buku')->contains(fn (?string $b) => mb_strtolower($b ?? '') === mb_strtolower($dokumen->buku));

        return ($sisa ? to_route(static::RUTE.'.buku', ['judul' => $dokumen->buku]) : to_route(static::RUTE))->with('sukses', __(':x berhasil dihapus.', ['x' => $dokumen->judul]));
    }

    private function terlihat(Request $request): Builder
    {
        return (static::MODEL)::query()->terlihat($request->user());
    }

    private function kata(string $kalimat, array $isi = []): string
    {
        return __(static::KATA[$kalimat] ?? $kalimat, $isi);
    }

    /** Isian dari alamat; yang bukan teks (?judul[]=x) dianggap kosong. */
    private function teksAlamat(Request $request, string $nama): string
    {
        $v = $request->query($nama, '');

        return is_string($v) ? Str::limit(Str::squish($v), 150, '') : '';
    }

    private function milikku(Request $request, int $id): Sop
    {
        $sop = $this->terlihat($request)->findOrFail($id);
        abort_unless($sop->bisaDiubah($request->user()), 403);

        return $sop;
    }

    private function batasi(int $jumlah): void
    {
        abort_if($jumlah > self::MAKS_LANGKAH, response()->json(['message' => $this->kata('Maksimal :max langkah.', ['max' => self::MAKS_LANGKAH])], 422));
    }

    /** @param  array<string|null>  $berkas */
    private function buang(array $berkas): void
    {
        $berkas = array_values(array_filter($berkas));
        DB::afterCommit(fn () => Storage::disk('local')->delete($berkas));
    }
}
