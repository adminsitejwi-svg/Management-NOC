<?php

namespace App\Http\Controllers;

use App\Services\Sinkron;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Link GDOC, sama dengan app/Controllers/LinkGdoc.php di portal-toko3: Judul > Sub Judul (bisa bertingkat) > Link.
 * Siapa melihat apa ditentukan pemilik Judul, isi di bawahnya ikut:
 *   - dibuat user          : hanya user itu + Administrator
 *   - dibuat Administrator : semua akun bisa melihat, hanya Administrator yang bisa mengubah
 *   - dari dev.jwi.id      : hanya lihat, diubah di sana. Data pribadi akun portal hanya tampil untuk Administrator,
 *                            karena akun portal dan akun di sini tidak terhubung.
 */
class LinkGdocController extends Controller
{
    private const MAKS_BARIS = 50;

    private const JUDUL = 'md_link_gdoc_judul';

    private const SUB = 'md_link_gdoc_subjudul';

    private const LINK = 'd_link_gdoc';

    // ================= HAK LIHAT & UBAH =================

    private function admin(): bool
    {
        return request()->user()->isAdmin();
    }

    private function bolehUbah(object $judul): bool
    {
        return $judul->id >= Sinkron::BATAS
            && ($this->admin() || (! $judul->publik && (int) $judul->user_id === request()->user()->id));
    }

    private function cari(string $tabel, int $id): ?object
    {
        return $id ? DB::table($tabel)->find($id) : null;
    }

    /** Judul yang boleh diubah akun ini. */
    private function judulKu(int $id): ?object
    {
        $j = $this->cari(self::JUDUL, $id);

        return $j && $this->bolehUbah($j) ? $j : null;
    }

    /** Sub judul atau link yang judulnya boleh diubah akun ini. */
    private function isiKu(string $tabel, int $id): ?object
    {
        $r = $this->cari($tabel, $id);

        return $r && $this->judulKu((int) $r->judul_id) ? $r : null;
    }

    /** Pindah judul hanya di antara data pemilik yang sama, supaya data pribadi tidak menjadi publik atau milik akun lain. */
    private function bolehPindah(int $dari, int $ke): bool
    {
        $a = $this->cari(self::JUDUL, $dari);
        $b = $this->cari(self::JUDUL, $ke);

        return $dari === $ke || ($a && $b && (int) $a->publik === (int) $b->publik && ($a->publik || (int) $a->user_id === (int) $b->user_id));
    }

    // ================= HALAMAN =================

    public function index(): View
    {
        Sinkron::bangunkanGdoc();
        $saya = request()->user()->id;
        $judul = DB::table(self::JUDUL.' as j')->leftJoin('users as u', 'u.id', '=', 'j.user_id')
            ->when(! $this->admin(), fn (Builder $q) => $q->where(
                fn (Builder $w) => $w->where('j.publik', 1)->orWhere(fn (Builder $x) => $x->where('j.user_id', $saya)->where('j.id', '>=', Sinkron::BATAS))
            ))
            ->orderBy('j.judul')->get(['j.*', 'u.name'])
            ->map(fn ($j) => [
                'id' => (int) $j->id,
                'judul' => $j->judul,
                'publik' => (bool) $j->publik,
                'dev' => $j->id < Sinkron::BATAS,
                'pemilik' => ($j->id < Sinkron::BATAS ? $j->pemilik : $j->name) ?? 'Akun sudah dihapus',
                'grup' => $j->publik ? 'publik' : ($j->id < Sinkron::BATAS ? 'dev' : 'u').$j->user_id,
                'ubah' => $this->bolehUbah($j),
            ]);
        $ids = $judul->pluck('id');

        return view('link-gdoc', ['admin' => $this->admin(), 'data' => [
            'admin' => $this->admin(),
            'saya' => 'u'.$saya,
            'portal' => Sinkron::portal(),
            'judul' => $judul,
            'sub' => DB::table(self::SUB)->whereIn('judul_id', $ids)->orderBy('sub_judul')->get()
                ->map(fn ($s) => ['id' => (int) $s->id, 'judul_id' => (int) $s->judul_id, 'parent_id' => (int) $s->parent_id, 'sub_judul' => $s->sub_judul]),
            'link' => DB::table(self::LINK)->whereIn('judul_id', $ids)->orderBy('nama')->get()
                ->map(fn ($l) => ['id' => (int) $l->id, 'judul_id' => (int) $l->judul_id, 'subjudul_id' => (int) $l->subjudul_id, 'nama' => $l->nama, 'link' => $l->link, 'keterangan' => (string) $l->keterangan]),
            'url' => route('link-gdoc'),
            'popup' => session('popup'),
            'isian' => session('isian'),
            'error' => session('galat_gdoc'),
        ]]);
    }

    /** Tombol "Sinkronkan sekarang". */
    public function sinkron(): RedirectResponse
    {
        abort_unless($this->admin() && Sinkron::gdocDiatur(), 404);
        Sinkron::bangunkanGdoc(true);

        return back()->with('sukses', __('Sinkron sedang berjalan. Muat ulang halaman ini sebentar lagi.'));
    }

    // ================= BANTUAN =================

    private function rapi(mixed $v): string
    {
        return is_string($v) ? trim((string) preg_replace('/\s+/u', ' ', $v)) : '';
    }

    private function angka(string $k): int
    {
        $v = request()->post($k);

        return is_scalar($v) ? (int) $v : 0;
    }

    private function ke(string $pilih, string $pesan): RedirectResponse
    {
        return redirect()->to(route('link-gdoc').$pilih)->with('sukses', $pesan);
    }

    private function tolak(string $pesan, string $pilih = ''): RedirectResponse
    {
        return redirect()->to(route('link-gdoc').$pilih)->with('galat_gdoc', $pesan);
    }

    private function tidakAda(string $apa): RedirectResponse
    {
        return $this->tolak($apa.' tidak ditemukan atau tidak bisa diubah dari akun ini.');
    }

    /** Gagal: buka lagi pop up dengan isian sebelumnya. */
    private function gagal(string $popup, string $pesan): RedirectResponse
    {
        return $this->tolak($pesan)->with('popup', $popup)->with('isian', request()->except('_token'));
    }

    /** Tempat sub judul atau link di pohon, dipilih lagi setelah simpan atau hapus. */
    private static function pilih(int|string $judulId, int|string|null $subId): string
    {
        return $subId ? '?sub='.$subId : '?judul='.$judulId;
    }

    private function tambah(string $tabel, array $data): int
    {
        $id = max(Sinkron::BATAS, (int) DB::table($tabel)->max('id') + 1);
        DB::table($tabel)->insert(['id' => $id] + $data + ['created_at' => now('Asia/Jakarta')->toDateTimeString()]);

        return $id;
    }

    private function ubah(string $tabel, int $id, array $data): void
    {
        DB::table($tabel)->where('id', $id)->update($data + ['updated_at' => now('Asia/Jakarta')->toDateTimeString()]);
    }

    // ================= JUDUL =================

    private function validasiJudul(string $judul, int $pemilik, bool $publik, int $id = 0): ?string
    {
        if ($judul === '') {
            return 'Judul wajib diisi.';
        }
        if (mb_strlen($judul) > 150) {
            return 'Judul maksimal 150 karakter.';
        }
        $sama = DB::table(self::JUDUL)->where('judul', $judul)->where('publik', $publik)->where('id', '!=', $id)
            ->when(! $publik, fn (Builder $q) => $q->where('user_id', $pemilik)->where('id', '>=', Sinkron::BATAS))->exists();

        return $sama ? 'Judul "'.$judul.'" sudah ada.' : null;
    }

    public function simpanJudul(): RedirectResponse
    {
        $judul = $this->rapi(request()->post('judul'));
        $saya = request()->user()->id;
        if ($e = $this->validasiJudul($judul, $saya, $this->admin())) {
            return $this->gagal('judul', $e);
        }
        $id = DB::transaction(fn () => $this->tambah(self::JUDUL, ['user_id' => $saya, 'publik' => $this->admin(), 'judul' => $judul]));

        return $this->ke('?judul='.$id, 'Judul berhasil ditambahkan.');
    }

    public function ubahJudul(): RedirectResponse
    {
        if (! $lama = $this->judulKu($this->angka('id'))) {
            return $this->tidakAda('Judul');
        }
        $judul = $this->rapi(request()->post('judul'));
        if ($e = $this->validasiJudul($judul, (int) $lama->user_id, (bool) $lama->publik, (int) $lama->id)) {
            return $this->gagal('judul', $e);
        }
        $this->ubah(self::JUDUL, (int) $lama->id, ['judul' => $judul]);

        return $this->ke('?judul='.$lama->id, 'Judul berhasil diperbarui.');
    }

    public function hapusJudul(int $id): RedirectResponse
    {
        if (! $this->judulKu($id)) {
            return $this->tidakAda('Judul');
        }
        if (DB::table(self::SUB)->where('judul_id', $id)->exists() || DB::table(self::LINK)->where('judul_id', $id)->exists()) {
            return $this->tolak('Judul masih berisi Sub Judul / Link, hapus isinya dulu.', '?judul='.$id);
        }
        DB::table(self::JUDUL)->delete($id);

        return $this->ke('', 'Judul berhasil dihapus.');
    }

    // ================= SUB JUDUL =================

    /** id sub judul ini dan semua turunannya */
    private function turunan(int $id): array
    {
        $semua = $antri = [$id];
        while ($antri) {
            $antri = array_values(array_diff(DB::table(self::SUB)->whereIn('parent_id', $antri)->pluck('id')->map(intval(...))->all(), $semua));
            $semua = array_merge($semua, $antri);
        }

        return $semua;
    }

    private function isianSub(): array
    {
        return [
            'judul_id' => $this->angka('judul_id'),
            'parent_id' => $this->angka('parent_id') ?: null,
            'sub_judul' => $this->rapi(request()->post('sub_judul')),
        ];
    }

    private function validasiSub(array $f, int $id = 0): ?string
    {
        if (! $this->judulKu($f['judul_id'])) {
            return 'Judul wajib dipilih.';
        }
        if ($f['sub_judul'] === '') {
            return 'Sub Judul wajib diisi.';
        }
        if (mb_strlen($f['sub_judul']) > 150) {
            return 'Sub Judul maksimal 150 karakter.';
        }
        if ($f['parent_id']) {
            $induk = $this->cari(self::SUB, $f['parent_id']);
            if (! $induk || (int) $induk->judul_id !== $f['judul_id']) {
                return 'Induk Sub Judul tidak ada di Judul yang dipilih.';
            }
            if ($id && in_array($f['parent_id'], $this->turunan($id), true)) {
                return 'Sub Judul tidak bisa dimasukkan ke dalam dirinya sendiri.';
            }
        }

        return DB::table(self::SUB)->where($f)->where('id', '!=', $id)->exists() ? 'Sub Judul "'.$f['sub_judul'].'" sudah ada di tempat itu.' : null;
    }

    public function simpanSubjudul(): RedirectResponse
    {
        $f = $this->isianSub();
        if ($e = $this->validasiSub($f)) {
            return $this->gagal('subjudul', $e);
        }

        return $this->ke('?sub='.DB::transaction(fn () => $this->tambah(self::SUB, $f)), 'Sub Judul berhasil ditambahkan.');
    }

    public function ubahSubjudul(): RedirectResponse
    {
        if (! $lama = $this->isiKu(self::SUB, $this->angka('id'))) {
            return $this->tidakAda('Sub Judul');
        }
        $id = (int) $lama->id;
        $f = $this->isianSub();
        $e = $this->validasiSub($f, $id);
        if (! $e && ! $this->bolehPindah((int) $lama->judul_id, $f['judul_id'])) {
            $e = 'Sub Judul hanya bisa dipindah ke Judul milik akun yang sama.';
        }
        if ($e) {
            return $this->gagal('subjudul', $e);
        }
        DB::transaction(function () use ($id, $f, $lama) {
            $this->ubah(self::SUB, $id, $f);
            // Pindah judul: sub judul di dalamnya dan semua link-nya ikut.
            if ((int) $lama->judul_id !== $f['judul_id']) {
                $semua = $this->turunan($id);
                DB::table(self::SUB)->whereIn('id', $semua)->update(['judul_id' => $f['judul_id']]);
                DB::table(self::LINK)->whereIn('subjudul_id', $semua)->update(['judul_id' => $f['judul_id']]);
            }
        });

        return $this->ke('?sub='.$id, 'Sub Judul berhasil diperbarui.');
    }

    public function hapusSubjudul(int $id): RedirectResponse
    {
        if (! $s = $this->isiKu(self::SUB, $id)) {
            return $this->tidakAda('Sub Judul');
        }
        if (DB::table(self::SUB)->where('parent_id', $id)->exists() || DB::table(self::LINK)->where('subjudul_id', $id)->exists()) {
            return $this->tolak('Sub Judul masih berisi Sub Judul / Link, hapus isinya dulu.', '?sub='.$id);
        }
        DB::table(self::SUB)->delete($id);

        return $this->ke(self::pilih($s->judul_id, $s->parent_id), 'Sub Judul berhasil dihapus.');
    }

    // ================= LINK =================

    /** Judul dan Sub Judul tujuan link; string = pesan galat. */
    private function tempatLink(): array|string
    {
        $judulId = $this->angka('judul_id');
        $subId = $this->angka('subjudul_id') ?: null;
        if (! $this->judulKu($judulId)) {
            return 'Judul wajib dipilih.';
        }
        if ($subId && (int) $this->cari(self::SUB, $subId)?->judul_id !== $judulId) {
            return 'Sub Judul tidak ada di Judul yang dipilih.';
        }

        return ['judul_id' => $judulId, 'subjudul_id' => $subId];
    }

    /** Baris link dari form (nama[], link[], keterangan[]); baris kosong dilewati, string = pesan galat. */
    private function barisLink(): array|string
    {
        [$nama, $link, $ket] = array_map(fn ($k) => is_array($v = request()->post($k)) ? array_values($v) : [], ['nama', 'link', 'keterangan']);

        $baris = [];
        for ($i = 0, $n = max(count($nama), count($link)); $i < $n; $i++) {
            $b = [
                'nama' => $this->rapi($nama[$i] ?? ''),
                'link' => is_string($link[$i] ?? null) ? trim($link[$i]) : '',
                'keterangan' => is_string($ket[$i] ?? null) ? trim($ket[$i]) : '',
            ];
            if (implode('', $b) === '') {
                continue;
            }
            $ke = $n > 1 ? 'Link ke-'.($i + 1).': ' : '';
            if ($b['nama'] === '' || $b['link'] === '') {
                return $ke.'Nama dan Link wajib diisi.';
            }
            if (mb_strlen($b['nama']) > 150) {
                return $ke.'Nama maksimal 150 karakter.';
            }
            if (mb_strlen($b['keterangan']) > 5000) {
                return $ke.'Keterangan maksimal 5000 karakter.';
            }
            // Tanpa http(s):// dianggap https.
            if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $b['link'])) {
                $b['link'] = 'https://'.$b['link'];
            }
            if (strlen($b['link']) > 2000 || ! preg_match('#^https?://#i', $b['link']) || filter_var($b['link'], FILTER_VALIDATE_URL) === false) {
                return $ke.'Link tidak valid. Contoh: https://docs.google.com/document/d/...';
            }
            $b['keterangan'] = $b['keterangan'] ?: null;
            $baris[] = $b;
        }
        if (! $baris) {
            return 'Isi minimal satu link.';
        }

        return count($baris) > self::MAKS_BARIS ? 'Maksimal '.self::MAKS_BARIS.' link sekali simpan.' : $baris;
    }

    public function simpanLink(): RedirectResponse
    {
        $tempat = $this->tempatLink();
        $baris = is_string($tempat) ? $tempat : $this->barisLink();
        if (is_string($baris)) {
            return $this->gagal('link', $baris);
        }
        DB::transaction(fn () => array_map(fn ($b) => $this->tambah(self::LINK, $tempat + $b), $baris));

        return $this->ke(self::pilih($tempat['judul_id'], $tempat['subjudul_id']), count($baris).' link berhasil ditambahkan.');
    }

    public function ubahLink(): RedirectResponse
    {
        if (! $lama = $this->isiKu(self::LINK, $this->angka('id'))) {
            return $this->tidakAda('Link');
        }
        $tempat = $this->tempatLink();
        $baris = is_string($tempat) ? $tempat : $this->barisLink();
        if (! is_string($baris) && ! $this->bolehPindah((int) $lama->judul_id, $tempat['judul_id'])) {
            $baris = 'Link hanya bisa dipindah ke Judul milik akun yang sama.';
        }
        if (is_string($baris)) {
            return $this->gagal('link', $baris);
        }
        $this->ubah(self::LINK, (int) $lama->id, $tempat + $baris[0]);

        return $this->ke(self::pilih($tempat['judul_id'], $tempat['subjudul_id']), 'Link berhasil diperbarui.');
    }

    public function hapusLink(int $id): RedirectResponse
    {
        if (! $l = $this->isiKu(self::LINK, $id)) {
            return $this->tidakAda('Link');
        }
        DB::table(self::LINK)->delete($id);

        return $this->ke(self::pilih($l->judul_id, $l->subjudul_id), 'Link berhasil dihapus.');
    }
}
