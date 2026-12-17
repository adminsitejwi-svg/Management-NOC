<?php

namespace App\Http\Controllers;

use App\Models\Topologi;
use App\Services\TopologiDrawio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Topologi Jaringan: daftar kartu, halaman lihat, dan editor draw.io (public/drawio).
 * Saat disimpan, XML diagram masuk database dan PNG-nya ke storage/app/private/topologi.
 */
class TopologiController extends Controller
{
    private const FOLDER = 'topologi';

    /** XML tidak ikut diambil supaya halaman ringan. */
    public function index(): View
    {
        return view('topologi.index', [
            'topologi' => Topologi::select(['id', 'nama', 'keterangan', 'gambar', 'updated_by', 'updated_at'])
                ->orderByDesc('updated_at')->orderByDesc('id')->get(),
        ]);
    }

    /** Buat topologi baru, lalu langsung buka editor. */
    public function buat(Request $request): RedirectResponse
    {
        if (! $data = $this->info($request)) {
            return $this->namaSalah();
        }
        $baru = Topologi::create($data + ['created_by' => $data['updated_by']]);

        return to_route('topologi.editor', $baru);
    }

    /** Import topologi baru dari foto JPG atau PNG. */
    public function import(Request $request): RedirectResponse
    {
        if (! $data = $this->info($request)) {
            return $this->namaSalah();
        }

        $berkas = $request->file('gambar');
        if (! $berkas?->isValid()) {
            return to_route('topologi')->with('gagal', __('Foto topologi gagal diupload.'));
        }
        if ($berkas->getSize() > 20 * 1024 * 1024) {
            return to_route('topologi')->with('gagal', __('Ukuran foto terlalu besar (maks. 20 MB).'));
        }

        $info = @getimagesize($berkas->getPathname());
        $tipe = $info[2] ?? null;
        $ekstensi = match ($tipe) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            default => null,
        };
        if ($ekstensi === null) {
            return to_route('topologi')->with('gagal', __('File harus berupa foto JPG atau PNG.'));
        }

        $xml = TopologiDrawio::dariBerkas($berkas->getPathname(), $tipe, (int) ($info[0] ?? 0), (int) ($info[1] ?? 0));

        $jalur = $berkas->storeAs(self::FOLDER, 'import_'.Str::lower(Str::ulid()).'.'.$ekstensi, 'local');
        if (! $jalur) {
            return to_route('topologi')->with('gagal', __('Foto topologi gagal diupload.'));
        }

        try {
            Topologi::create($data + ['xml' => $xml, 'gambar' => $jalur, 'created_by' => $data['updated_by']]);
        } catch (\Throwable $e) {
            $this->hapusGambar($jalur);
            throw $e;
        }

        return to_route('topologi')->with('sukses', __('Topologi berhasil diimport ke format draw.io dan siap diedit.'));
    }

    public function ubah(Request $request, Topologi $topologi): RedirectResponse
    {
        if (! $data = $this->info($request)) {
            return $this->namaSalah();
        }
        $topologi->update($data);

        return to_route('topologi')->with('sukses', __('Info topologi berhasil diperbarui.'));
    }

    public function lihat(Topologi $topologi): View
    {
        return view('topologi.lihat', ['t' => $topologi]);
    }

    public function editor(Topologi $topologi): View
    {
        return view('topologi.editor', ['t' => $topologi]);
    }

    /** Kiriman editor: xml + PNG (format xmlpng dari draw.io, jadi PNG-nya bisa dibuka lagi di draw.io). */
    public function diagram(Request $request, Topologi $topologi): JsonResponse
    {
        $xml = (string) $request->input('xml');
        if (! Str::contains($xml, ['<mxfile', '<mxGraphModel'])) {
            return $this->tolak(__('Isi diagram tidak valid.'));
        }

        $berkas = $request->file('gambar');
        if (! $berkas?->isValid()) {
            return $this->tolak(__('Gambar topologi gagal diupload.'));
        }
        if ($berkas->getSize() > 20 * 1024 * 1024) {
            return $this->tolak(__('Gambar topologi terlalu besar (maks. 20 MB).'));
        }
        if ((@getimagesize($berkas->getPathname())[2] ?? null) !== IMAGETYPE_PNG) {
            return $this->tolak(__('Gambar topologi harus berformat PNG.'));
        }

        $lama = $topologi->gambar;
        $baru = $berkas->storeAs(self::FOLDER, $topologi->id.'_'.Str::lower(Str::ulid()).'.png', 'local');
        if (! $baru) {
            return $this->tolak(__('Gambar topologi gagal diupload.'));
        }
        $topologi->update(['xml' => $xml, 'gambar' => $baru, 'updated_by' => Str::limit($request->user()->name, 100, '')]);
        $this->hapusGambar($lama);

        return response()->json(['status' => 'ok', 'waktu' => $topologi->waktu()]);
    }

    public function gambar(Topologi $topologi): StreamedResponse
    {
        abort_unless($topologi->adaGambar(), 404);

        return Storage::disk('local')->response($topologi->gambar, null, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    /** Nama berkas = nama topologi. */
    public function unduh(Topologi $topologi): StreamedResponse|RedirectResponse
    {
        if (! $topologi->adaGambar()) {
            return to_route('topologi')->with('gagal', __('Gambar topologi belum ada. Buka editor lalu simpan dulu.'));
        }
        $nama = trim(preg_replace('/[^A-Za-z0-9 _.-]+/', '', $topologi->nama), ' .') ?: 'topologi';
        $ekstensi = strtolower(pathinfo((string) $topologi->gambar, PATHINFO_EXTENSION)) ?: 'png';

        return Storage::disk('local')->download($topologi->gambar, $nama.'.'.$ekstensi);
    }

    public function hapus(Topologi $topologi): RedirectResponse
    {
        $topologi->delete();
        $this->hapusGambar($topologi->gambar);

        return to_route('topologi')->with('sukses', __('Topologi berhasil dihapus.'));
    }

    private function info(Request $request): ?array
    {
        $nama = trim((string) $request->string('nama'));
        if ($nama === '' || mb_strlen($nama) > 150) {
            return null;
        }

        return [
            'nama' => $nama,
            'keterangan' => Str::limit(trim((string) $request->string('keterangan')), 5000, '') ?: null,
            'updated_by' => Str::limit($request->user()->name, 100, ''),
        ];
    }

    private function namaSalah(): RedirectResponse
    {
        return to_route('topologi')->with('gagal', __('Nama topologi wajib diisi (maks. 150 karakter).'));
    }

    private function hapusGambar(?string $berkas): void
    {
        if ($berkas !== null) {
            Storage::disk('local')->delete($berkas);
        }
    }

    private function tolak(string $pesan): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $pesan], 422);
    }
}
