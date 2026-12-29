<?php

namespace App\Http\Controllers;

use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiEkspor;
use App\Services\Wiki\WikiHtml;
use App\Services\Wiki\WikiImpor;
use App\Services\Wiki\WikiSinkron;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wiki JWI (Management > Wiki JWI): dokumentasi Rak > Buku > Bab > Halaman, disalin otomatis dari wiki.jwi.id.
 * Kodenya sama dengan app/Controllers/Wiki.php di portal-toko3 (dev.jwi.id).
 *
 * Data & izin : App\Services\Wiki\WikiData      HTML    : App\Services\Wiki\WikiHtml
 * Ekspor      : App\Services\Wiki\WikiEkspor    Impor   : App\Services\Wiki\WikiImpor
 * Sinkron     : App\Services\Wiki\WikiSinkron   Tampilan: resources/views/wiki, public/css|js/wiki-*
 */
class WikiController extends Controller
{
    private const MAKS_GAMBAR   = 20 * 1024 * 1024;
    private const MAKS_LAMPIRAN = 40 * 1024 * 1024;

    private WikiData $wiki;

    /** Semua aksi lewat sini. Jam di wiki disimpan dan ditampilkan dalam WIB. */
    public function callAction($method, $parameters)
    {
        $zona = date_default_timezone_get();
        $awal = DB::transactionLevel();
        date_default_timezone_set('Asia/Jakarta');
        $this->wiki = new WikiData();
        try {
            return $this->{$method}(...array_values($parameters));
        } catch (WikiDitolak $e) {
            DB::rollBack($awal);

            return $this->tolak($e->getMessage(), $e->getCode() ?: 403);
        } finally {
            date_default_timezone_set($zona);
        }
    }

    private function tolak(string $pesan, int $kode)
    {
        if (request()->ajax()) {
            return response()->json(['ok' => false, 'pesan' => $pesan], $kode);
        }

        return redirect()->to(url('wiki'))->with('gagal', $pesan);
    }

    private function json(array $d)
    {
        return response()->json(['ok' => true] + $d);
    }

    private function url(array $i): string
    {
        return url('wiki/' . $i['tipe'] . '/' . $i['id']);
    }

    private function ke(array $i, string $pesan)
    {
        return redirect()->to($this->url($i))->with('sukses', $pesan);
    }

    /** Ambil item + cek izin; berhenti kalau tidak ada / tidak boleh */
    private function item($id, string $aksi = 'lihat', ?string $tipe = null, bool $lengkap = false): array
    {
        $i = $this->wiki->ambil((int) $id, $lengkap);
        // item yang tidak boleh dilihat diperlakukan sama dengan yang tidak ada
        if (! $i || ($tipe && $i['tipe'] !== $tipe) || ! $this->wiki->boleh($i)) {
            throw new WikiDitolak('Halaman wiki tidak ditemukan, atau Anda tidak punya izin membukanya.', 404);
        }
        if ($aksi !== 'lihat' && ! $this->wiki->boleh($i, $aksi)) {
            throw new WikiDitolak('Anda tidak punya izin untuk aksi ini pada "' . $i['judul'] . '".');
        }

        return $i;
    }

    private function khususAdmin(): void
    {
        if (! $this->wiki->isAdmin()) {
            throw new WikiDitolak('Halaman ini khusus Administrator.');
        }
    }

    private function tampil(string $view, array $data = [])
    {
        $isi = wk_view($view, $data + ['wiki' => $this->wiki, 'judulHalaman' => 'Wiki JWI'], true);
        // Judul tab cukup nama halamannya.
        $judul = preg_match('~<!--judul:(.*?)-->~s', $isi, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : 'Wiki JWI';

        return view('wiki.bingkai', ['isi' => $isi, 'judul' => $judul]);
    }

    /** Pilihan tampilan (kartu/daftar) & urutan, diingat selama login */
    private function pilihan(string $kunci, string $default, array $boleh): string
    {
        $v = request()->query($kunci);
        if (is_string($v) && in_array($v, $boleh, true)) {
            session()->put('wiki_' . $kunci, $v);
        }

        return session()->get('wiki_' . $kunci) ?: $default;
    }

    // ------------------------------------------------------------------ Beranda & daftar

    public function index()
    {
        $awal = $this->wiki->atur('beranda', 'default');
        if ($awal === 'rak' || $awal === 'buku') {
            return $this->daftar($awal);
        }
        if (ctype_digit((string) $awal) && ($h = $this->wiki->ambil((int) $awal)) && $this->wiki->boleh($h)) {
            return $this->halaman($h['id']);
        }

        // rak beserta bukunya langsung di beranda; buku tanpa rak dikumpulkan di akhir
        $rak   = $this->wiki->daftar('rak');
        $dirak = [];
        foreach ($rak as $n => $r) {
            $rak[$n]['buku'] = $this->wiki->bukuDiRak((int) $r['id']);
            $dirak += array_flip(array_column($rak[$n]['buku'], 'id'));
        }

        return $this->tampil('beranda', [
            'rak'       => $rak,
            'lepas'     => array_values(array_filter($this->wiki->daftar('buku'), static fn ($b) => ! isset($dirak[$b['id']]))),
            'sinkronAkhir' => $this->wiki->atur('sinkron_akhir'),
            'draft'     => $this->draftSaya(),
            'dilihat'   => $this->wiki->terakhirDilihat(8),
            'favorit'   => $this->wiki->favorit(6),
            'terbaru'   => $this->wiki->terbaru(10),
            'aktivitas' => $this->wiki->aktivitasTerbaru(10),
            'jumlah'    => array_map(fn ($t) => count($this->wiki->daftar($t)), array_combine(array_keys(WikiData::TIPE), array_keys(WikiData::TIPE))),
        ]);
    }

    private function draftSaya(): array
    {
        return $this->wiki->db->table('d_wiki_draft')->select('id, halaman_id, buku_id, judul, updated_at')
            ->where('user_id', $this->wiki->userId())->orderBy('updated_at', 'DESC')->limit(10)->get()->getResultArray();
    }

    public function daftar(string $tipe)
    {
        $urut = $this->pilihan('urut', 'judul', ['judul', 'created_at', 'updated_at']);
        $arah = $this->pilihan('arah', 'asc', ['asc', 'desc']);

        return $this->tampil('daftar', [
            'tipe'    => $tipe,
            'items'   => $this->wiki->daftar($tipe, $urut, $arah),
            'mode'    => $this->pilihan('mode', 'kartu', ['kartu', 'baris']),
            'urut'    => $urut,
            'arah'    => $arah,
            'dilihat' => $this->wiki->terakhirDilihat(5, $tipe),
            'populer' => $this->wiki->populer(5, $tipe),
            'baru'    => array_slice($this->wiki->daftar($tipe, 'created_at', 'desc'), 0, 5),
        ]);
    }

    public function favoritSaya()
    {
        return $this->tampil('senarai', ['judul' => 'Favorit Saya', 'ikon' => 'ti-star', 'items' => $this->wiki->favorit(), 'kosong' => 'Belum ada favorit. Buka rak, buku, bab, atau halaman lalu klik Favorit.']);
    }

    public function terbaru()
    {
        $hal = max(1, (int) request()->query('hal'));

        return $this->tampil('senarai', [
            'judul' => 'Halaman Terbaru Diubah', 'ikon' => 'ti-clock-edit', 'items' => $this->wiki->terbaru(30, ($hal - 1) * 30),
            'kosong' => 'Belum ada halaman.', 'hal' => $hal, 'lanjut' => count($this->wiki->terbaru(1, $hal * 30)) > 0,
        ]);
    }

    public function daftarTag()
    {
        $nama = request()->query('nama');
        $peta = [];
        // hanya tag dari isi yang boleh dilihat
        $q = $this->wiki->db->table('d_wiki_tag t')->select('t.nama, t.nilai, w.id, w.tipe, w.buku_id, w.bab_id, w.pemilik_id')
            ->join('d_wiki w', 'w.id = t.item_id')->where('w.deleted_at', null)->orderBy('t.nama')->orderBy('t.nilai');
        if (is_string($nama) && $nama !== '') {
            $q->where('t.nama', $nama);
        }
        foreach ($this->wiki->saring($q->get()->getResultArray()) as $r) {
            $k = is_string($nama) && $nama !== '' ? $r['nama'] . "\0" . $r['nilai'] : $r['nama'];
            $peta[$k] ??= ['nama' => $r['nama'], 'nilai' => [], 'total' => 0, 'rak' => 0, 'buku' => 0, 'bab' => 0, 'halaman' => 0];
            $peta[$k]['nilai'][$r['nilai']] = true;
            $peta[$k]['total']++;
            $peta[$k][$r['tipe']]++;
        }

        return $this->tampil('tag', ['tag' => array_values($peta), 'nama' => is_string($nama) ? $nama : '']);
    }

    // ------------------------------------------------------------------ Lihat

    public function rak($id)
    {
        $rak = $this->item($id, 'lihat', 'rak');
        $this->wiki->catatDilihat((int) $id);

        return $this->tampil('rak', ['item' => $rak, 'buku' => $this->wiki->bukuDiRak((int) $id), 'mode' => $this->pilihan('mode', 'kartu', ['kartu', 'baris'])] + $this->samping($rak));
    }

    public function buku($id)
    {
        $buku = $this->item($id, 'lihat', 'buku');
        $this->wiki->catatDilihat((int) $id);

        return $this->tampil('buku', ['item' => $buku, 'isi' => $this->wiki->isiBuku((int) $id, true), 'rak' => $this->wiki->rakDariBuku((int) $id)] + $this->samping($buku));
    }

    public function bab($id)
    {
        $bab = $this->item($id, 'lihat', 'bab');
        $this->wiki->catatDilihat((int) $id);
        $isi = $this->wiki->isiBuku((int) $bab['buku_id']);

        return $this->tampil('bab', ['item' => $bab, 'isi' => $this->wiki->halamanBab((int) $id, true), 'navBuku' => $isi, 'apit' => $this->apit($isi, (int) $id)] + $this->samping($bab));
    }

    public function halaman($id)
    {
        $h = $this->item($id, 'lihat', 'halaman', true);
        $this->wiki->catatDilihat((int) $id);
        $isi = $this->wiki->isiBuku((int) $h['buku_id']);

        return $this->tampil('halaman', [
            'item'      => $h,
            'html'      => WikiHtml::tampil($this->sisipan((string) $h['html'], [(int) $id])),
            'daftarIsi' => WikiHtml::daftarIsi((string) $h['html']),
            'navBuku'   => $isi,
            'apit'      => $this->apit($isi, (int) $id),
            'lampiran'  => $this->wiki->lampiran((int) $id),
            'komentar'  => $this->wiki->db->table('d_wiki_komentar')->where('halaman_id', $id)->orderBy('id')->get()->getResultArray(),
            'draftSaya' => $this->wiki->boleh($h, 'ubah') && $this->wiki->db->table('d_wiki_draft')->where(['user_id' => $this->wiki->userId(), 'halaman_id' => $id])->countAllResults() > 0,
        ] + $this->samping($h));
    }

    private function samping(array $item): array
    {
        $id = (int) $item['id'];

        return [
            'judulHalaman' => $item['judul'] . ' - Wiki JWI',
            'asal'         => WikiSinkron::asal($this->wiki, $item),
            'tag'          => $this->wiki->tag($id),
            'tautan'       => count($this->wiki->ditautkanDari($id)),
            'favorit'      => $this->wiki->db->table('d_wiki_favorit')->where(['user_id' => $this->wiki->userId(), 'item_id' => $id])->countAllResults() > 0,
            'pantau'       => $this->wiki->levelPantau($id),
            'riwayat'      => $item['tipe'] === 'halaman' ? [] : $this->wiki->aktivitasTerbaru(6, $item),
        ];
    }

    private function apit(array $isi, int $id): array
    {
        $rata = WikiData::ratakan($isi);
        foreach ($rata as $n => $i) {
            if ((int) $i['id'] === $id) {
                return [$rata[$n - 1] ?? null, $rata[$n + 1] ?? null];
            }
        }

        return [null, null];
    }

    /** {{@12}} menyisipkan isi halaman 12, {{@12#bkmrk-x}} satu bagiannya saja */
    private function sisipan(string $html, array $jejak): string
    {
        return preg_replace_callback('~(?:<p>\s*)?\{\{@\s*(\d+)(?:#([\w-]+))?\s*\}\}(?:\s*</p>)?~', function ($m) use ($jejak) {
            $h = $this->wiki->ambil((int) $m[1], true);
            if (! $h || $h['tipe'] !== 'halaman' || in_array((int) $m[1], $jejak, true) || count($jejak) > 3 || ! $this->wiki->boleh($h)) {
                return '';
            }
            $isi = (string) $h['html'];
            if (! empty($m[2])) {
                $dom = (new \Masterminds\HTML5(['disable_html_ns' => true]))->loadHTML('<!doctype html><html><body>' . $isi . '</body></html>');
                $el  = (new \DOMXPath($dom))->query('//*[@id="' . $m[2] . '"]')->item(0);
                $isi = $el ? (new \Masterminds\HTML5(['disable_html_ns' => true]))->saveHTML($el) : '';
            }

            return $this->sisipan($isi, array_merge($jejak, [(int) $m[1]]));
        }, $html) ?? $html;
    }

    public function tautan($id)
    {
        $i = $this->item($id);

        return $this->tampil('senarai', ['judul' => 'Ditautkan dari', 'ikon' => 'ti-link', 'induk' => $i, 'items' => $this->wiki->ditautkanDari((int) $id), 'kosong' => 'Tidak ada isi wiki yang menautkan ke sini.']);
    }

    // ------------------------------------------------------------------ Rak, buku, bab: tambah & ubah

    public function tambah(string $tipe)
    {
        $induk = null;
        if ($tipe === 'bab') {
            $induk = $this->item(request()->query('buku'), 'buat', 'buku');
        } elseif ($tipe === 'buku' && request()->query('rak')) {
            $induk = $this->item(request()->query('rak'), 'ubah', 'rak');
        }

        return $this->tampil('form', ['tipe' => $tipe, 'item' => null, 'induk' => $induk, 'tag' => [], 'semuaBuku' => $tipe === 'rak' ? $this->wiki->daftar('buku') : [], 'bukuRak' => [], 'template' => $this->daftarTemplate()]);
    }

    public function ubah($id)
    {
        $i = $this->item($id, 'ubah');
        if ($i['tipe'] === 'halaman') {
            return $this->editor($this->item($id, 'ubah', null, true));
        }

        return $this->tampil('form', [
            'tipe' => $i['tipe'], 'item' => $i, 'induk' => $this->wiki->induk((int) $i['buku_id']), 'tag' => $this->wiki->tag((int) $id),
            'semuaBuku' => $i['tipe'] === 'rak' ? $this->wiki->daftar('buku') : [], 'bukuRak' => $i['tipe'] === 'rak' ? $this->wiki->bukuDiRak((int) $id) : [],
            'template' => $this->daftarTemplate(),
        ]);
    }

    private function daftarTemplate(): array
    {
        return $this->wiki->saring($this->wiki->db->table('d_wiki')->select(WikiData::KOLOM)->where(['tipe' => 'halaman', 'template' => 1, 'deleted_at' => null])->orderBy('judul')->get()->getResultArray());
    }

    private function tagPost(): array
    {
        $nama = (array) request()->post('tag_nama');
        $isi  = (array) request()->post('tag_nilai');

        return array_map(static fn ($n, $v) => ['nama' => (string) $n, 'nilai' => (string) $v], $nama, array_pad($isi, count($nama), ''));
    }

    public function simpan()
    {
        $tipe  = (string) request()->post('tipe');
        $id    = (int) request()->post('id');
        $judul = trim((string) request()->post('judul'));
        if (! in_array($tipe, ['rak', 'buku', 'bab'], true)) {
            throw new WikiDitolak('Data tidak valid.', 422);
        }
        $lama  = $id ? $this->item($id, 'ubah', $tipe) : null;
        $induk = null;
        if (! $lama && $tipe === 'bab') {
            $induk = $this->item(request()->post('buku_id'), 'buat', 'buku');
        } elseif (! $lama && $tipe === 'buku' && request()->post('rak_id')) {
            $induk = $this->item(request()->post('rak_id'), 'ubah', 'rak');
        }
        if ($judul === '' || mb_strlen($judul) > 255) {
            return redirect()->back()->withInput()->with('gagal', 'Nama wajib diisi (maksimal 255 karakter).');
        }

        $data = ['judul' => $judul, 'deskripsi' => mb_substr(trim((string) request()->post('deskripsi')), 0, 2000) ?: null];
        if ($tipe !== 'rak') {
            $data['template_id'] = (int) request()->post('template_id') ?: null;
        }

        $file = request()->file('sampul');
        if ($tipe !== 'bab' && $file) {
            $g = $file->isValid() && $file->getSize() <= self::MAKS_GAMBAR
                ? $this->wiki->simpanGambar(file_get_contents($file->getPathname()), '', $file->getClientOriginalName(), 'sampul') : null;
            if (! $g) {
                return redirect()->back()->withInput()->with('gagal', 'Gambar sampul harus PNG, JPG, GIF, atau WebP (maks. 20 MB).');
            }
            $data['sampul_id'] = $g;
        } elseif (request()->post('hapus_sampul')) {
            $data['sampul_id'] = null;
        }

        if ($lama) {
            $this->wiki->ubah($id, $data);
        } else {
            $id = $this->wiki->buat($data + ['tipe' => $tipe] + ($tipe === 'bab' ? ['buku_id' => $induk['id']] : []));
            if ($tipe === 'buku' && $induk) {
                $this->wiki->aturRakBuku((int) $induk['id'], array_merge($this->idBukuRak((int) $induk['id']), [$id]));
            }
        }
        $this->wiki->simpanTag($id, $this->tagPost());
        if ($tipe === 'rak') {
            $pilih = array_map('intval', array_filter(explode(',', (string) request()->post('buku_urut'))));
            $boleh = array_map('intval', array_column($this->wiki->daftar('buku'), 'id'));
            // buku di rak yang tidak boleh dilihat akun ini tidak ikut terlepas
            $sembunyi = array_diff($this->idBukuRak($id), $boleh);
            $this->wiki->aturRakBuku($id, array_merge(array_intersect($pilih, $boleh), $sembunyi));
        }
        $baru = $this->wiki->ambil($id);
        $this->wiki->aktivitas($lama ? 'ubah' : 'buat', $baru);

        return $this->ke($baru, WikiData::TIPE[$tipe][0] . ' berhasil disimpan.');
    }

    private function idBukuRak(int $rakId): array
    {
        return array_map('intval', array_column($this->wiki->db->table('d_wiki_rak_buku')->where('rak_id', $rakId)->orderBy('urutan')->get()->getResultArray(), 'buku_id'));
    }

    // ------------------------------------------------------------------ Halaman: tulis & ubah

    public function tulis()
    {
        $draft = null;
        if ($d = (int) request()->query('draft')) {
            $draft = $this->wiki->db->table('d_wiki_draft')->where(['id' => $d, 'user_id' => $this->wiki->userId()])->get()->getRowArray();
            if (! $draft) {
                throw new WikiDitolak('Draft tidak ditemukan.', 404);
            }
            if ($draft['halaman_id']) {
                return redirect()->to(url('wiki/ubah/' . $draft['halaman_id']));
            }
        }
        $bab  = ($b = $draft['bab_id'] ?? request()->query('bab')) ? $this->item($b, 'buat', 'bab') : null;
        $buku = $this->item($bab['buku_id'] ?? $draft['buku_id'] ?? request()->query('buku'), $bab ? 'lihat' : 'buat', 'buku');

        $h = ['id' => 0, 'tipe' => 'halaman', 'judul' => '', 'html' => '', 'markdown' => null, 'editor' => $this->wiki->atur('editor', 'wysiwyg'), 'buku_id' => $buku['id'], 'bab_id' => $bab['id'] ?? null, 'template' => 0, 'updated_at' => null];
        $tpl = (int) ($bab['template_id'] ?? 0) ?: (int) $buku['template_id'];
        if (! $draft && $tpl && ($t = $this->wiki->ambil($tpl, true)) && $t['template'] && $this->wiki->boleh($t)) {
            $h['html'] = $t['html'];
            $h['editor'] = $t['editor'];
            $h['markdown'] = $t['markdown'];
        }

        return $this->editor($h, $draft);
    }

    private function editor(array $h, ?array $draft = null)
    {
        if ($h['id']) {
            $draft = $this->wiki->db->table('d_wiki_draft')->where(['user_id' => $this->wiki->userId(), 'halaman_id' => $h['id']])->get()->getRowArray();
        }
        $isi = $draft ? array_merge($h, ['judul' => $draft['judul'], 'html' => $draft['html'], 'markdown' => $draft['markdown'], 'editor' => $draft['editor']]) : $h;

        return $this->tampil('editor', [
            'item'     => $h,
            'isi'      => $isi,
            'draft'    => $draft,
            'asal'     => $h['id'] ? WikiSinkron::asal($this->wiki, $h) : null,
            'buku'     => $this->wiki->induk((int) $h['buku_id']),
            'bab'      => $this->wiki->induk((int) $h['bab_id']),
            'tag'      => $h['id'] ? $this->wiki->tag((int) $h['id']) : [],
            'lampiran' => $h['id'] ? $this->wiki->lampiran((int) $h['id']) : [],
            'template' => $this->daftarTemplate(),
            'lain'     => $h['id'] ? $this->sedangDiubah((int) $h['id']) : [],
            'judulHalaman' => ($h['id'] ? 'Ubah: ' . $h['judul'] : 'Halaman Baru') . ' - Wiki JWI',
        ]);
    }

    /** Nama akun lain yang sedang mengubah halaman ini (draft aktif 1 jam terakhir) */
    private function sedangDiubah(int $id): array
    {
        $batas = date('Y-m-d H:i:s', strtotime($this->wiki->now()) - 3600);

        return array_map(fn ($r) => $this->wiki->namaUser($r['user_id']), $this->wiki->db->table('d_wiki_draft')->select('user_id')
            ->where('halaman_id', $id)->where('user_id !=', $this->wiki->userId())->where('updated_at >=', $batas)->get()->getResultArray());
    }

    public function simpanHalaman()
    {
        $id   = (int) request()->post('id');
        $lama = $id ? $this->item($id, 'ubah', 'halaman') : null;
        $bab  = null;
        if (! $lama) {
            $bab  = request()->post('bab_id') ? $this->item(request()->post('bab_id'), 'buat', 'bab') : null;
            $buku = $this->item($bab['buku_id'] ?? request()->post('buku_id'), $bab ? 'lihat' : 'buat', 'buku');
        }

        // file lampiran dicek dulu, supaya halaman tidak tersimpan separuh
        $file = array_filter(Arr::wrap(request()->file('lampiran')));
        foreach ($file as $f) {
            if (! $f->isValid() || $f->getSize() > self::MAKS_LAMPIRAN) {
                throw new WikiDitolak('Lampiran "' . $f->getClientOriginalName() . '" gagal diupload (maks. 40 MB per file).', 422);
            }
        }

        $judul = mb_substr(trim((string) request()->post('judul')), 0, 255) ?: 'Halaman Baru';
        if (! $lama) {
            $id = $this->wiki->buat(['tipe' => 'halaman', 'judul' => $judul, 'buku_id' => $buku['id'], 'bab_id' => $bab['id'] ?? null]);
        }
        $this->wiki->simpanIsi(
            $id,
            $judul,
            (string) request()->post('html'),
            request()->post('markdown'),
            (string) request()->post('editor'),
            trim((string) request()->post('ringkasan')) ?: ($lama ? null : 'Halaman dibuat'),
            ['template' => request()->post('template') ? 1 : 0]
        );
        $this->wiki->simpanTag($id, $this->tagPost());

        foreach ($file as $f) {
            $nama = bin2hex(random_bytes(16)) . '.bin';
            $ukuran = $f->getSize();
            $asli   = $f->getClientOriginalName();
            $f->move(WikiData::folder('lampiran'), $nama);
            $this->wiki->tambahLampiran($id, $asli, $nama, null, $ukuran);
        }
        $links = (array) request()->post('link_url');
        foreach ((array) request()->post('link_nama') as $n => $nama) {
            $url = WikiHtml::amanUrl((string) ($links[$n] ?? ''));
            if ($url && preg_match('~^(https?|ftps?)://~i', $url)) {
                $this->wiki->tambahLampiran($id, trim((string) $nama) ?: $url, null, $url);
            }
        }
        foreach ((array) request()->post('hapus_lampiran') as $lid) {
            if ($l = $this->wiki->db->table('d_wiki_lampiran')->where(['id' => (int) $lid, 'halaman_id' => $id])->get()->getRowArray()) {
                $this->wiki->hapusLampiran($l);
            }
        }

        $dr = $this->wiki->db->table('d_wiki_draft')->where('user_id', $this->wiki->userId());
        $lama ? $dr->where('halaman_id', $id)->delete() : $dr->where('id', (int) request()->post('draft_id'))->where('halaman_id', null)->delete();

        $h = $this->wiki->ambil($id);
        $this->wiki->aktivitas($lama ? 'ubah' : 'buat', $h);
        $this->wiki->beritahu($lama ? 'pembaruan' : 'baru', $h);

        return $this->json(['url' => $this->url($h)]);
    }

    /** Simpan draft otomatis (AJAX) */
    public function draft()
    {
        $id = (int) request()->post('id');
        $tabel = $this->wiki->db->table('d_wiki_draft');
        $data = [
            'judul' => mb_substr((string) request()->post('judul'), 0, 255), 'editor' => request()->post('editor') === 'markdown' ? 'markdown' : 'wysiwyg',
            'html' => WikiHtml::bersihkan((string) request()->post('html'), fn ($b, $m) => $this->wiki->simpanGambar($b, $m, 'tempelan', 'gambar', $id ?: null)),
            'markdown' => WikiHtml::simpanMarkdown((string) request()->post('markdown')), 'updated_at' => $this->wiki->now(),
        ];
        $peringatan = null;
        if ($id) {
            $h = $this->item($id, 'ubah', 'halaman');
            $lama = $tabel->where(['user_id' => $this->wiki->userId(), 'halaman_id' => $id])->get()->getRowArray();
            if ($h['updated_at'] !== request()->post('versi')) {
                $peringatan = 'Halaman ini sudah diubah oleh ' . $this->wiki->namaUser($h['updated_by']) . ' sejak Anda membukanya. Menyimpan akan menimpa versinya (versi itu tetap ada di Revisi).';
            } elseif ($lain = $this->sedangDiubah($id)) {
                $peringatan = implode(', ', $lain) . ' juga sedang mengubah halaman ini.';
            }
        } else {
            $bab  = request()->post('bab_id') ? $this->item(request()->post('bab_id'), 'buat', 'bab') : null;
            $buku = $this->item($bab['buku_id'] ?? request()->post('buku_id'), $bab ? 'lihat' : 'buat', 'buku');
            $data += ['buku_id' => $buku['id'], 'bab_id' => $bab['id'] ?? null];
            $lama = $tabel->where(['id' => (int) request()->post('draft_id'), 'user_id' => $this->wiki->userId(), 'halaman_id' => null])->get()->getRowArray();
        }
        if ($lama) {
            $this->wiki->db->table('d_wiki_draft')->where('id', $lama['id'])->update($data);
            $did = (int) $lama['id'];
        } else {
            $this->wiki->db->table('d_wiki_draft')->insert($data + ['user_id' => $this->wiki->userId(), 'halaman_id' => $id ?: null]);
            $did = (int) $this->wiki->db->insertID();
        }

        return $this->json(['draft_id' => $did, 'waktu' => date('H:i', strtotime($data['updated_at'])), 'peringatan' => $peringatan]);
    }

    public function hapusDraft()
    {
        $this->wiki->db->table('d_wiki_draft')->where(['id' => (int) request()->post('draft_id'), 'user_id' => $this->wiki->userId()])->delete();
        $tujuan = (int) request()->post('id');

        return redirect()->to(url($tujuan ? 'wiki/ubah/' . $tujuan : 'wiki'))->with('sukses', 'Draft dibuang.');
    }

    /** HTML -> Markdown, dipakai saat berganti editor */
    public function konversi()
    {
        $html = WikiHtml::bersihkan((string) request()->post('html'));

        return $this->json(['markdown' => WikiHtml::tampilMarkdown(WikiHtml::keMarkdown($html))]);
    }

    public function isiTemplate($id)
    {
        $h = $this->item($id, 'lihat', 'halaman', true);
        if (! $h['template']) {
            throw new WikiDitolak('Halaman ini bukan template.', 404);
        }

        return $this->json(['html' => WikiHtml::tampil($h['html']), 'markdown' => WikiHtml::tampilMarkdown($h['markdown'] ?: WikiHtml::keMarkdown((string) $h['html']))]);
    }

    // ------------------------------------------------------------------ Gambar & lampiran

    public function unggahGambar()
    {
        $f = request()->file('gambar') ?? request()->file('file');
        if (! $f || ! $f->isValid()) {
            throw new WikiDitolak('Gambar gagal diupload.', 422);
        }
        if ($f->getSize() > self::MAKS_GAMBAR) {
            throw new WikiDitolak('Gambar terlalu besar (maks. 20 MB).', 422);
        }
        $hid = (int) request()->post('halaman_id');
        if ($hid) {
            $this->item($hid, 'ubah', 'halaman');
        }
        $jenis = request()->post('jenis') === 'drawio' ? 'drawio' : 'gambar';
        $id    = $this->wiki->simpanGambar(file_get_contents($f->getPathname()), '', $f->getClientOriginalName(), $jenis, $hid ?: null);
        if (! $id) {
            throw new WikiDitolak('Jenis gambar tidak didukung. Pakai PNG, JPG, GIF, atau WebP.', 422);
        }

        return $this->json(['id' => $id, 'url' => url('wiki/gambar/' . $id), 'nama' => $f->getClientOriginalName()]);
    }

    public function gambar($id)
    {
        $g    = $this->wiki->gambar((int) $id);
        $path = $g ? WikiData::folder('gambar') . basename($g['file']) : '';
        if (! $g || ! is_file($path) || ! $this->wiki->bolehGambar($g)) {
            return response('Gambar tidak ditemukan.', 404, ['Content-Type' => 'text/plain']);
        }
        $etag = '"' . substr($g['file'], 0, 32) . '"';
        $kepala = ['Cache-Control' => 'private, max-age=86400', 'ETag' => $etag];
        if (request()->header('If-None-Match') === $etag) {
            return response('', 304, $kepala);
        }

        return response(file_get_contents($path), 200, $kepala + ['Content-Type' => $g['mime'], 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Galeri gambar untuk editor */
    public function galeri()
    {
        $hal  = max(1, (int) request()->query('hal'));
        $cari = trim((string) request()->query('cari'));
        $q    = $this->wiki->db->table('d_wiki_gambar')->where('jenis !=', 'sampul');
        if ($cari !== '') {
            $q->like('nama', $cari);
        }
        if ($h = (int) request()->query('halaman')) {
            $q->where('halaman_id', $h);
        }
        $semua = array_values(array_filter($q->orderBy('id', 'DESC')->limit(600)->get()->getResultArray(), fn ($g) => $this->wiki->bolehGambar($g)));

        return $this->json([
            'gambar' => array_map(fn ($g) => [
                'id' => (int) $g['id'], 'nama' => $g['nama'], 'jenis' => $g['jenis'], 'url' => url('wiki/gambar/' . $g['id']),
                'oleh' => $this->wiki->namaUser($g['created_by']), 'ukuran' => (int) $g['ukuran'],
                'hapus' => $this->wiki->isAdmin() || (int) $g['created_by'] === $this->wiki->userId(),
            ], array_slice($semua, ($hal - 1) * 24, 24)),
            'lanjut' => count($semua) > $hal * 24,
        ]);
    }

    public function hapusGambar($id)
    {
        $g = $this->wiki->gambar((int) $id);
        if (! $g || (! $this->wiki->isAdmin() && (int) $g['created_by'] !== $this->wiki->userId())) {
            throw new WikiDitolak('Gambar hanya bisa dihapus oleh yang mengupload atau Administrator.');
        }
        if ($this->wiki->db->table('d_wiki_referensi')->where(['ke_jenis' => 'gambar', 'ke_id' => $id])->countAllResults()
            || $this->wiki->db->table('d_wiki')->where('sampul_id', $id)->countAllResults()) {
            throw new WikiDitolak('Gambar masih dipakai di halaman wiki, jadi tidak dihapus.', 422);
        }
        $this->wiki->hapusGambar($g);

        return $this->json([]);
    }

    public function lampiran($id)
    {
        $l = $this->wiki->db->table('d_wiki_lampiran')->where('id', (int) $id)->get()->getRowArray();
        if (! $l) {
            throw new WikiDitolak('Lampiran tidak ditemukan.', 404);
        }
        $this->item($l['halaman_id'], 'lihat', 'halaman');
        if ($l['link']) {
            return redirect()->to($l['link']);
        }
        $path = WikiData::folder('lampiran') . basename($l['file']);
        if (! is_file($path)) {
            throw new WikiDitolak('File lampiran tidak ada di server.', 404);
        }
        // selalu diunduh (tidak dibuka di browser) supaya file HTML/SVG tidak bisa menjalankan script
        return response()->download($path, str_replace(['"', '/', '\\', "\r", "\n", '%'], '_', $l['nama']), ['Content-Type' => 'application/octet-stream']);
    }

    // ------------------------------------------------------------------ Salin, pindah, urut, konversi tipe

    /** Buku & bab tujuan yang boleh ditambah isi */
    private function tujuan(bool $denganBab): array
    {
        $out = [];
        foreach ($this->wiki->daftar('buku') as $b) {
            $bab = $denganBab ? array_filter($this->wiki->isiBuku((int) $b['id']), fn ($i) => $i['tipe'] === 'bab' && $this->wiki->boleh($i, 'buat')) : [];
            if ($this->wiki->boleh($b, 'buat') || $bab) {
                $out[] = ['buku' => $b, 'boleh' => $this->wiki->boleh($b, 'buat'), 'bab' => $bab];
            }
        }

        return $out;
    }

    /** "buku:3" / "bab:9" -> [buku_id, bab_id] */
    private function uraiTujuan(string $v, bool $bolehBab): array
    {
        [$t, $id] = array_pad(explode(':', $v, 2), 2, 0);
        if ($t === 'bab' && $bolehBab) {
            $bab = $this->item($id, 'buat', 'bab');

            return [(int) $bab['buku_id'], (int) $bab['id']];
        }

        return [(int) $this->item($id, 'buat', 'buku')['id'], null];
    }

    public function formSalin($id)
    {
        $i = $this->item($id);

        return $this->tampil('tujuan', ['item' => $i, 'aksi' => 'salin', 'tujuan' => in_array($i['tipe'], ['bab', 'halaman'], true) ? $this->tujuan($i['tipe'] === 'halaman') : []]);
    }

    public function salin($id)
    {
        $i     = $this->item($id);
        $judul = mb_substr(trim((string) request()->post('judul')), 0, 255) ?: $i['judul'];
        $ke    = [];
        if (in_array($i['tipe'], ['bab', 'halaman'], true)) {
            [$ke['buku_id'], $ke['bab_id']] = $this->uraiTujuan((string) request()->post('tujuan'), $i['tipe'] === 'halaman');
        }
        @set_time_limit(300);
        $baru = $this->wiki->ambil($this->wiki->salin($i, $judul, $ke));
        $this->wiki->aktivitas('buat_salin', $baru);

        return $this->ke($baru, 'Berhasil disalin.');
    }

    public function formPindah($id)
    {
        $i = $this->item($id, 'ubah');
        if (! in_array($i['tipe'], ['bab', 'halaman'], true)) {
            throw new WikiDitolak('Hanya bab dan halaman yang bisa dipindah.', 422);
        }

        return $this->tampil('tujuan', ['item' => $i, 'aksi' => 'pindah', 'tujuan' => $this->tujuan($i['tipe'] === 'halaman')]);
    }

    public function pindah($id)
    {
        $i = $this->item($id, 'ubah');
        if (! in_array($i['tipe'], ['bab', 'halaman'], true) || ! $this->wiki->boleh($i, 'hapus')) {
            throw new WikiDitolak('Anda tidak punya izin memindahkan "' . $i['judul'] . '".');
        }
        [$buku, $bab] = $this->uraiTujuan((string) request()->post('tujuan'), $i['tipe'] === 'halaman');
        $this->wiki->pindah($i, $buku, $bab);
        $this->wiki->aktivitas('pindah', $i);

        return $this->ke($i, 'Berhasil dipindahkan.');
    }

    public function formUrut($id)
    {
        $b = $this->item($id, 'ubah', 'buku');

        return $this->tampil('urut', ['item' => $b, 'isi' => $this->wiki->isiBuku((int) $id)]);
    }

    public function urut($id)
    {
        $b     = $this->item($id, 'ubah', 'buku');
        $susun = json_decode((string) request()->post('susunan'), true);
        $ada   = array_column(WikiData::ratakan($this->wiki->isiBuku((int) $id)), null, 'id');
        if (! is_array($susun)) {
            throw new WikiDitolak('Urutan tidak valid.', 422);
        }
        $n = 0;
        $pasang = function ($iid, ?int $bab) use (&$n, $ada) {
            $i = $ada[(int) $iid] ?? null;
            if (! $i) {
                return;
            }
            $data = ['urutan' => ++$n];
            if ($i['tipe'] === 'halaman' && (int) $i['bab_id'] !== (int) $bab) {
                $this->item($iid, 'ubah');
                $data['bab_id'] = $bab;
            }
            $this->wiki->ubah((int) $iid, $data, false);
        };
        $this->wiki->db->transStart();
        foreach ($susun as $s) {
            $pasang($s['id'] ?? 0, null);
            if (($ada[(int) ($s['id'] ?? 0)]['tipe'] ?? '') === 'bab') {
                foreach ((array) ($s['halaman'] ?? []) as $h) {
                    $pasang($h, (int) $s['id']);
                }
            }
        }
        $this->wiki->db->transComplete();
        $this->wiki->aktivitas('urut', $b);

        return $this->ke($b, 'Urutan isi buku disimpan.');
    }

    /** Bab -> buku, atau buku -> rak (bab jadi buku, halaman lepas jadi satu buku) */
    public function ubahJadi($id)
    {
        $i = $this->item($id, 'ubah');
        if (! $this->wiki->boleh($i, 'hapus')) {
            throw new WikiDitolak('Anda tidak punya izin mengonversi "' . $i['judul'] . '".');
        }
        $db = $this->wiki->db;
        $jadiBuku = function (array $bab) use ($db) {
            $this->wiki->ubah((int) $bab['id'], ['tipe' => 'buku', 'buku_id' => null, 'bab_id' => null]);
            $db->table('d_wiki')->where('bab_id', $bab['id'])->update(['buku_id' => $bab['id'], 'bab_id' => null]);
        };
        $db->transStart();
        if ($i['tipe'] === 'bab') {
            $jadiBuku($i);
        } elseif ($i['tipe'] === 'buku') {
            $isi  = $this->wiki->isiBuku((int) $id);
            $daftar = [];
            foreach ($isi as $x) {
                if ($x['tipe'] === 'bab') {
                    $jadiBuku($x);
                    $daftar[] = (int) $x['id'];
                }
            }
            $rakId = $this->wiki->buat(['tipe' => 'rak', 'judul' => $i['judul'], 'deskripsi' => $i['deskripsi'], 'sampul_id' => $i['sampul_id']]);
            $this->wiki->simpanTag($rakId, $this->wiki->tag((int) $id));
            if ($db->table('d_wiki')->where('buku_id', $id)->countAllResults()) {
                $daftar[] = (int) $id;
                $this->wiki->ubah((int) $id, ['judul' => mb_substr($i['judul'], 0, 245) . ' - Halaman']);
            } else {
                $this->wiki->keSampah($i);
            }
            $this->wiki->aturRakBuku($rakId, $daftar);
        } else {
            $db->transComplete();
            throw new WikiDitolak('Item ini tidak bisa dikonversi.', 422);
        }
        $db->transComplete();
        $baru = $this->wiki->ambil($rakId ?? (int) $id);
        $this->wiki->aktivitas('konversi', $baru);

        return $this->ke($baru, 'Berhasil dikonversi menjadi ' . strtolower(WikiData::TIPE[$baru['tipe']][0]) . '.');
    }

    // ------------------------------------------------------------------ Izin

    public function formIzin($id)
    {
        $i = $this->item($id);
        if (! $this->wiki->bolehAturIzin($i)) {
            throw new WikiDitolak('Izin hanya bisa diatur oleh pemilik atau Administrator.');
        }
        $aturan = array_column($this->wiki->db->table('d_wiki_izin')->where('item_id', $id)->get()->getResultArray(), null, 'role_id');

        return $this->tampil('izin', ['item' => $i, 'aturan' => $aturan, 'role' => $this->daftarRole(), 'users' => $this->wiki->semuaUser()]);
    }

    private function daftarRole(): array
    {
        return $this->wiki->db->table('roles')->select('id, nama')->where('admin', 0)->orderBy('nama')->get()->getResultArray();
    }

    public function izin($id)
    {
        $i = $this->item($id);
        if (! $this->wiki->bolehAturIzin($i)) {
            throw new WikiDitolak('Izin hanya bisa diatur oleh pemilik atau Administrator.');
        }
        $baris = [];
        if (request()->post('khusus')) {
            $kirim = (array) request()->post('izin');
            foreach (array_merge([0], array_column($this->daftarRole(), 'id')) as $r) {
                $b = ['role_id' => (int) $r];
                foreach (['lihat', 'buat', 'ubah', 'hapus'] as $a) {
                    $b[$a] = empty($kirim[$r][$a]) ? 0 : 1;
                }
                $baris[] = $b;
            }
        }
        $this->wiki->simpanIzin((int) $id, $baris);
        $pemilik = (int) request()->post('pemilik_id');
        if ($pemilik && isset($this->wiki->semuaUser()[$pemilik])) {
            $this->wiki->ubah((int) $id, ['pemilik_id' => $pemilik], false);
        }
        // rak: izin bisa disalin ke semua buku di dalamnya
        $salin = 0;
        if ($i['tipe'] === 'rak' && request()->post('salin_buku')) {
            foreach ($this->wiki->bukuDiRak((int) $id) as $b) {
                if ($this->wiki->bolehAturIzin($b)) {
                    $this->wiki->simpanIzin((int) $b['id'], $baris);
                    $salin++;
                }
            }
        }
        $this->wiki->aktivitas('izin', $i);

        return redirect()->to(url('wiki/izin/' . $id))->with('sukses', 'Izin disimpan' . ($salin ? ' dan disalin ke ' . $salin . ' buku' : '') . '.');
    }

    // ------------------------------------------------------------------ Revisi

    public function revisi($id)
    {
        $h = $this->item($id, 'lihat', 'halaman');

        return $this->tampil('revisi', ['item' => $h, 'revisi' => $this->wiki->db->table('d_wiki_revisi')
            ->select('id, nomor, judul, editor, ringkasan, created_by, created_at')->where('halaman_id', $id)->orderBy('nomor', 'DESC')->get()->getResultArray()]);
    }

    private function ambilRevisi($rid, string $aksi = 'lihat'): array
    {
        $r = $this->wiki->db->table('d_wiki_revisi')->where('id', (int) $rid)->get()->getRowArray();
        if (! $r) {
            throw new WikiDitolak('Revisi tidak ditemukan.', 404);
        }

        return [$r, $this->item($r['halaman_id'], $aksi, 'halaman')];
    }

    public function lihatRevisi($rid)
    {
        [$r, $h] = $this->ambilRevisi($rid);

        return $this->tampil('revisi_lihat', ['item' => $h, 'r' => $r, 'html' => WikiHtml::tampil($r['html']), 'banding' => null]);
    }

    public function bandingRevisi($rid)
    {
        [$r, $h] = $this->ambilRevisi($rid);
        $lama = $this->wiki->db->table('d_wiki_revisi')->where('halaman_id', $h['id'])->where('nomor <', $r['nomor'])->orderBy('nomor', 'DESC')->limit(1)->get()->getRowArray();

        return $this->tampil('revisi_lihat', ['item' => $h, 'r' => $r, 'html' => '', 'banding' => WikiHtml::banding((string) ($lama['html'] ?? ''), (string) $r['html']), 'lama' => $lama]);
    }

    public function pulihkanRevisi($rid)
    {
        [$r, $h] = $this->ambilRevisi($rid, 'ubah');
        $this->wiki->simpanIsi((int) $h['id'], $r['judul'], (string) $r['html'], $r['markdown'], $r['editor'], 'Dipulihkan dari revisi #' . $r['nomor']);
        $this->wiki->aktivitas('revisi', $h);
        $this->wiki->beritahu('pembaruan', $h);

        return $this->ke($h, 'Halaman dikembalikan ke revisi #' . $r['nomor'] . '.');
    }

    public function hapusRevisi($rid)
    {
        [$r, $h] = $this->ambilRevisi($rid, 'hapus');
        if ((int) $r['nomor'] === (int) $h['jml_revisi']) {
            throw new WikiDitolak('Revisi yang sedang dipakai tidak bisa dihapus.', 422);
        }
        $this->wiki->db->table('d_wiki_revisi')->where('id', $r['id'])->delete();
        $this->wiki->aktivitas('hapus_revisi', $h);

        return redirect()->to(url('wiki/revisi/' . $h['id']))->with('sukses', 'Revisi #' . $r['nomor'] . ' dihapus.');
    }

    // ------------------------------------------------------------------ Komentar, favorit, pantau, notifikasi

    public function komentar()
    {
        $h   = $this->item(request()->post('halaman_id'), 'lihat', 'halaman');
        $isi = mb_substr(trim((string) request()->post('isi')), 0, 5000);
        if ($isi === '') {
            return redirect()->to($this->url($h) . '#komentar')->with('gagal', 'Komentar masih kosong.');
        }
        $induk = null;
        if ($iid = (int) request()->post('induk_id')) {
            $induk = $this->wiki->db->table('d_wiki_komentar')->where(['id' => $iid, 'halaman_id' => $h['id']])->get()->getRowArray();
        }
        $this->wiki->db->table('d_wiki_komentar')->insert([
            'halaman_id' => $h['id'], 'induk_id' => $induk ? ($induk['induk_id'] ?: $induk['id']) : null, 'isi' => $isi,
            'created_by' => $this->wiki->userId(), 'created_at' => $this->wiki->now(),
        ]);
        $kid = $this->wiki->db->insertID();
        $this->wiki->aktivitas('komentar', $h);
        $this->wiki->beritahu('komentar', $h, $induk ? (int) $induk['created_by'] : null);

        return redirect()->to($this->url($h) . '#komentar-' . $kid)->with('sukses', 'Komentar ditambahkan.');
    }

    private function ambilKomentar($id, bool $milikSendiri = true): array
    {
        $k = $this->wiki->db->table('d_wiki_komentar')->where('id', (int) $id)->get()->getRowArray();
        if (! $k) {
            throw new WikiDitolak('Komentar tidak ditemukan.', 404);
        }
        $h = $this->item($k['halaman_id'], 'lihat', 'halaman');
        if (! $this->wiki->isAdmin() && (int) $k['created_by'] !== $this->wiki->userId() && ($milikSendiri || ! $this->wiki->boleh($h, 'ubah'))) {
            throw new WikiDitolak('Komentar ini hanya bisa diubah oleh penulisnya atau Administrator.');
        }

        return [$k, $h];
    }

    public function ubahKomentar($id)
    {
        [$k, $h] = $this->ambilKomentar($id);
        $isi = mb_substr(trim((string) request()->post('isi')), 0, 5000);
        if ($isi !== '') {
            $this->wiki->db->table('d_wiki_komentar')->where('id', $k['id'])->update(['isi' => $isi, 'updated_by' => $this->wiki->userId(), 'updated_at' => $this->wiki->now()]);
        }

        return redirect()->to($this->url($h) . '#komentar-' . $k['id'])->with('sukses', 'Komentar diperbarui.');
    }

    public function hapusKomentar($id)
    {
        [$k, $h] = $this->ambilKomentar($id);
        // balasan tetap ada, naik menjadi komentar utama
        $this->wiki->db->table('d_wiki_komentar')->where('induk_id', $k['id'])->update(['induk_id' => null]);
        $this->wiki->db->table('d_wiki_komentar')->where('id', $k['id'])->delete();
        $this->wiki->aktivitas('hapus_komentar', $h);

        return redirect()->to($this->url($h) . '#komentar')->with('sukses', 'Komentar dihapus.');
    }

    public function arsipKomentar($id)
    {
        [$k, $h] = $this->ambilKomentar($id, false);
        $this->wiki->db->table('d_wiki_komentar')->where('id', $k['id'])->update(['arsip' => $k['arsip'] ? 0 : 1]);

        return redirect()->to($this->url($h) . '#komentar')->with('sukses', $k['arsip'] ? 'Komentar dikeluarkan dari arsip.' : 'Komentar diarsipkan.');
    }

    public function favorit($id)
    {
        $i = $this->item($id);
        $k = ['user_id' => $this->wiki->userId(), 'item_id' => $i['id']];
        $t = $this->wiki->db->table('d_wiki_favorit');
        if ($ada = $t->where($k)->countAllResults()) {
            $this->wiki->db->table('d_wiki_favorit')->where($k)->delete();
        } else {
            $this->wiki->db->table('d_wiki_favorit')->insert($k + ['created_at' => $this->wiki->now()]);
        }

        return $this->ke($i, $ada ? 'Dihapus dari favorit.' : 'Ditambahkan ke favorit.');
    }

    public function pantau($id)
    {
        $i = $this->item($id);
        $k = ['user_id' => $this->wiki->userId(), 'item_id' => $i['id']];
        $this->wiki->db->table('d_wiki_pantau')->where($k)->delete();
        $level = (string) request()->post('level');
        if (isset(WikiData::PANTAU[$level])) {
            $this->wiki->db->table('d_wiki_pantau')->insert($k + ['level' => $level]);
        }

        return $this->ke($i, isset(WikiData::PANTAU[$level]) ? 'Pantau: ' . WikiData::PANTAU[$level][0] . '.' : 'Pantauan kembali ke bawaan.');
    }

    public function notifikasi()
    {
        $rows = $this->wiki->db->table('d_wiki_notifikasi')->where('user_id', $this->wiki->userId())->orderBy('id', 'DESC')->limit(200)->get()->getResultArray();
        foreach ($rows as $n => $r) {
            $rows[$n]['item'] = $this->wiki->induk((int) $r['item_id']);
            if (! $this->wiki->boleh($rows[$n]['item'])) {
                unset($rows[$n]);
            }
        }
        $pantau = $this->wiki->saring($this->wiki->db->table('d_wiki_pantau p')->select('w.id, w.tipe, w.judul, w.buku_id, w.bab_id, w.pemilik_id, p.level')
            ->join('d_wiki w', 'w.id = p.item_id')->where('p.user_id', $this->wiki->userId())->where('w.deleted_at', null)->orderBy('w.judul')->get()->getResultArray());
        $isi = $this->tampil('notifikasi', ['rows' => $rows, 'pantau' => $pantau]);
        $this->wiki->db->table('d_wiki_notifikasi')->where('user_id', $this->wiki->userId())->update(['dibaca' => 1]);

        return $isi;
    }

    // ------------------------------------------------------------------ Hapus, ekspor, impor, cari

    public function hapus($id)
    {
        $i = $this->item($id, 'hapus');
        $this->wiki->keSampah($i);
        $this->wiki->aktivitas('hapus', $i);
        $ke = $i['tipe'] === 'rak' ? 'wiki/rak' : ($i['tipe'] === 'buku' ? 'wiki/buku' : ($i['bab_id'] ? 'wiki/bab/' . $i['bab_id'] : 'wiki/buku/' . $i['buku_id']));

        return redirect()->to(url($ke))->with('sukses', '"' . $i['judul'] . '" dipindahkan ke Sampah. Administrator bisa memulihkannya.');
    }

    public function ekspor($id, string $format)
    {
        $i = $this->item($id);
        if ($i['tipe'] === 'rak') {
            throw new WikiDitolak('Rak tidak bisa diekspor. Ekspor bukunya satu per satu.', 422);
        }
        $e    = new WikiEkspor($this->wiki);
        $nama = trim(preg_replace('/[^\w .()-]+/u', ' ', $i['judul'])) ?: 'wiki';
        if ($format === 'zip') {
            $path = $e->zip($i);
            $isi  = file_get_contents($path);
            @unlink($path);
        } else {
            $isi = match ($format) {
                'html' => $e->html($i),
                'pdf'  => $e->pdf($i),
                'txt'  => $e->teks($i),
                'md'   => $e->markdown($i),
            };
        }

        return response()->streamDownload(fn () => print $isi, $nama . '.' . $format, ['Content-Type' => 'application/octet-stream']);
    }

    public function formImpor()
    {
        return $this->tampil('impor', ['tujuan' => $this->tujuan(true)]);
    }

    public function impor()
    {
        $file = array_filter(Arr::wrap(request()->file('zip')));
        if (! $file) {
            return redirect()->to(url('wiki/impor'))->with('gagal', 'Pilih file ZIP dulu.');
        }
        $buku = $bab = null;
        if ($t = (string) request()->post('tujuan')) {
            [$buku, $bab] = $this->uraiTujuan($t, true);
        }
        $ok = $gagal = [];
        foreach ($file as $f) {
            try {
                if (! $f->isValid()) {
                    throw new \RuntimeException('gagal diupload (cek batas ukuran upload server).');
                }
                $im   = new WikiImpor($this->wiki);
                $item = $im->jalankan($f->getPathname(), $buku, $bab);
                $ok[] = ['item' => $item, 'jumlah' => $im->jumlah, 'peringatan' => $im->peringatan];
            } catch (\RuntimeException $e) {
                $gagal[] = $f->getClientOriginalName() . ': ' . $e->getMessage();
            }
        }

        return $this->tampil('impor', ['tujuan' => $this->tujuan(true), 'ok' => $ok, 'gagal' => $gagal]);
    }

    public function cari()
    {
        $f = request()->query();
        $f = array_filter($f, static fn ($v) => is_string($v) || is_array($v));
        $r = $this->wiki->cari($f);
        $hal = max(1, (int) ($f['hal'] ?? 1));

        return $this->tampil('cari', ['f' => $f, 'total' => count($r['hasil']), 'hasil' => array_slice($r['hasil'], ($hal - 1) * 20, 20), 'kata' => $r['kata'], 'hal' => $hal, 'di' => $this->wiki->induk((int) ($f['di'] ?? 0)), 'judulHalaman' => 'Cari - Wiki JWI']);
    }

    /** Saran cepat (kotak cari & sisip tautan di editor) */
    public function cariCepat()
    {
        $r = $this->wiki->cari(['q' => (string) request()->query('q')]);

        return $this->json(['hasil' => array_map(fn ($i) => [
            'judul' => $i['judul'], 'tipe' => $i['tipe'], 'url' => $this->url($i), 'buku' => $this->wiki->induk((int) $i['buku_id'])['judul'] ?? '',
        ], array_slice($r['hasil'], 0, 8))]);
    }

    // ------------------------------------------------------------------ Administrator

    public function sampah()
    {
        $this->khususAdmin();
        $rows = $this->wiki->db->table('d_wiki')->select(WikiData::KOLOM)->where('hapus_id = id')->orderBy('deleted_at', 'DESC')->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['isi']   = $this->wiki->db->table('d_wiki')->where('hapus_id', $r['id'])->countAllResults() - 1;
            $r['induk'] = $r['buku_id'] ? $this->wiki->ambil((int) $r['buku_id'], false, true) : null;
        }

        return $this->tampil('sampah', ['rows' => $rows]);
    }

    private function itemSampah($id): array
    {
        $this->khususAdmin();
        $i = $this->wiki->ambil((int) $id, false, true);
        if (! $i || (int) $i['hapus_id'] !== (int) $i['id']) {
            throw new WikiDitolak('Item tidak ada di sampah.', 404);
        }

        return $i;
    }

    public function pulihkanSampah($id)
    {
        $i   = $this->itemSampah($id);
        $err = $this->wiki->pulihkan($i);
        if ($err) {
            return redirect()->to(url('wiki/sampah'))->with('gagal', $err);
        }
        $this->wiki->aktivitas('pulih', $i);

        return redirect()->to(url('wiki/sampah'))->with('sukses', '"' . $i['judul'] . '" dipulihkan.');
    }

    public function hapusSampah($id)
    {
        $i = $this->itemSampah($id);
        $n = $this->wiki->hapusPermanen($i);
        $this->wiki->aktivitas('hapus_permanen', $i);

        return redirect()->to(url('wiki/sampah'))->with('sukses', $n . ' item dihapus permanen.');
    }

    public function kosongkanSampah()
    {
        $this->khususAdmin();
        $n = 0;
        foreach ($this->wiki->db->table('d_wiki')->select(WikiData::KOLOM)->where('hapus_id = id')->get()->getResultArray() as $i) {
            $n += $this->wiki->hapusPermanen($i);
        }
        $this->wiki->aktivitas('hapus_permanen', [], 'Sampah dikosongkan (' . $n . ' item)');

        return redirect()->to(url('wiki/sampah'))->with('sukses', 'Sampah dikosongkan, ' . $n . ' item dihapus permanen.');
    }

    public function audit()
    {
        $this->khususAdmin();
        $f = ['user' => (int) request()->query('user'), 'aksi' => (string) request()->query('aksi'), 'dari' => (string) request()->query('dari'), 'sampai' => (string) request()->query('sampai')];
        $hal = max(1, (int) request()->query('hal'));
        $q   = $this->wiki->db->table('d_wiki_aktivitas');
        if ($f['user']) {
            $q->where('user_id', $f['user']);
        }
        if ($f['aksi'] !== '') {
            $q->where('aksi', $f['aksi']);
        }
        foreach (['dari' => ['>=', ' 00:00:00'], 'sampai' => ['<=', ' 23:59:59']] as $k => [$op, $jam]) {
            if (preg_match('/^\d{4}-\d\d-\d\d$/', $f[$k])) {
                $q->where('created_at ' . $op, $f[$k] . $jam);
            }
        }
        $total = $q->countAllResults(false);

        return $this->tampil('audit', [
            'rows' => $q->orderBy('id', 'DESC')->limit(50, ($hal - 1) * 50)->get()->getResultArray(), 'total' => $total, 'hal' => $hal, 'f' => $f,
            'users' => $this->wiki->semuaUser(), 'aksi' => array_column($this->wiki->db->table('d_wiki_aktivitas')->select('aksi')->distinct()->orderBy('aksi')->get()->getResultArray(), 'aksi'),
        ]);
    }

    public function pengaturan()
    {
        $this->khususAdmin();
        $db = $this->wiki->db;

        return $this->tampil('pengaturan', [
            'beranda' => $this->wiki->atur('beranda', 'default'), 'editor' => $this->wiki->atur('editor', 'wysiwyg'), 'halaman' => $this->wiki->daftar('halaman'),
            'gambar'  => $db->table('d_wiki_gambar')->select('COUNT(*) AS n, COALESCE(SUM(ukuran),0) AS u', false)->get()->getRowArray(),
            'sampah'  => $db->table('d_wiki')->where('deleted_at IS NOT NULL')->countAllResults(),
            'sinkron' => [
                'token' => WikiSinkron::terpasang(), 'akhir' => $this->wiki->atur('sinkron_akhir'), 'galat' => $this->wiki->atur('sinkron_galat'),
                'cron' => WikiSinkron::perintahCron(),
                // jadwal 10 menit; lewat 30 menit berarti jadwalnya berhenti
                'telat' => ($a = $this->wiki->atur('sinkron_akhir')) && strtotime($this->wiki->now()) - strtotime($a) > 1800,
                'halaman' => $db->table('d_wiki_sinkron')->like('kunci', 'halaman:', 'after')->countAllResults(),
                'bentrok' => $db->table('d_wiki_sinkron s')->select('w.id, w.tipe, w.judul, s.url')->join('d_wiki w', 'w.id = s.lokal_id AND w.deleted_at IS NULL')
                    ->where('s.bentrok', 1)->like('s.kunci', 'halaman:', 'after')->get()->getResultArray(),
            ],
        ]);
    }

    /** Tombol "Sinkronkan Sekarang": dikerjakan sepotong-sepotong, browser memanggil lagi sampai sisa = 0 */
    public function sinkron()
    {
        $this->khususAdmin();
        @set_time_limit(180);
        try {
            // userId 0: tercatat sebagai Sistem, sama seperti jadwal otomatis
            return $this->json((new WikiSinkron(new WikiData(0, true)))->jalankan(12));
        } catch (\RuntimeException $e) {
            throw new WikiDitolak($e->getMessage(), 422);
        }
    }

    /**
     * Cadangan bila cron tidak ada: dipanggil wiki.js selama Wiki JWI terbuka, oleh siapa pun yang punya akses.
     * Hanya bekerja bila sinkron terakhir lewat 11 menit, jadi tidak pernah menyela cron yang normal.
     */
    public function sinkronOtomatis()
    {
        if (! WikiSinkron::terpasang()) {
            return $this->json(['jalan' => false, 'sisa' => 0]);
        }
        $lewat = fn (string $k) => time() - (int) strtotime((string) $this->wiki->atur($k, '2000-01-01')) > 660;
        if (! $lewat('sinkron_akhir') || ! $lewat('sinkron_coba')) {
            return $this->json(['jalan' => false, 'sisa' => 0]);
        }
        $this->wiki->simpanAtur('sinkron_coba', $this->wiki->now()); // gagal pun baru dicoba lagi 11 menit kemudian
        @set_time_limit(180);
        try {
            $h = (new WikiSinkron(new WikiData(0, true)))->jalankan(12);
        } catch (\Throwable $e) {
            Log::warning('Sinkron wiki: ' . $e->getMessage()); // Administrator melihatnya di Pengaturan

            return $this->json(['jalan' => false, 'sisa' => 0]);
        }
        if ($h['sisa']) {
            $this->wiki->simpanAtur('sinkron_coba', '2000-01-01');
        }

        return $this->json(['jalan' => true, 'sisa' => $h['sisa']]);
    }

    public function pakaiSumber($id)
    {
        $this->khususAdmin();
        WikiSinkron::pakaiSumber($this->wiki, $this->item($id, 'ubah', 'halaman'));

        return redirect()->to(url('wiki/pengaturan'))->with('sukses', 'Versi dari wiki sumber diambil pada sinkron berikutnya. Versi di sini tetap ada di Revisi.');
    }

    public function simpanPengaturan()
    {
        $this->khususAdmin();
        switch ((string) request()->post('aksi')) {
            case 'gambar':
                $n = 0;
                foreach ($this->wiki->gambarTakTerpakai((bool) request()->post('abaikan_revisi')) as $g) {
                    $this->wiki->hapusGambar($g);
                    $n++;
                }
                $this->wiki->aktivitas('bersih', [], $n . ' gambar tidak terpakai dihapus');
                $pesan = $n . ' gambar tidak terpakai dihapus.';
                break;
            case 'referensi':
                $n = 0;
                $q = $this->wiki->db->table('d_wiki')->select('id, html')->where('tipe', 'halaman')->get();
                foreach ($q->getResultArray() as $h) {
                    $this->wiki->simpanReferensi((int) $h['id'], (string) $h['html']);
                    $n++;
                }
                $pesan = 'Indeks tautan ' . $n . ' halaman dibuat ulang.';
                break;
            default:
                $b = (string) request()->post('beranda');
                if ($b === 'halaman') {
                    $b = (string) (int) request()->post('beranda_id');
                }
                $this->wiki->simpanAtur('beranda', in_array($b, ['default', 'rak', 'buku'], true) || (int) $b > 0 ? $b : 'default');
                $this->wiki->simpanAtur('editor', request()->post('editor') === 'markdown' ? 'markdown' : 'wysiwyg');
                $this->wiki->aktivitas('atur', [], 'Pengaturan wiki');
                $pesan = 'Pengaturan disimpan.';
        }

        return redirect()->to(url('wiki/pengaturan'))->with('sukses', $pesan);
    }
}
