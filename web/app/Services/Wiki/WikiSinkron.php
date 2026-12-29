<?php

namespace App\Services\Wiki;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Sinkron otomatis satu arah: wiki BookStack (wiki.jwi.id) -> Wiki NOC, lewat REST API-nya.
 *
 * .env:
 *   wiki.url         = https://wiki.jwi.id
 *   wiki.tokenId     = ...      (di wiki: Profil > Access & Security > API Tokens > Create Token)
 *   wiki.tokenSecret = ...
 *
 * - Hanya membaca; tidak pernah menulis ke wiki sumber.
 * - Hanya isi yang berubah (updated_at) yang diambil ulang, jadi bisa dijalankan sering.
 * - Halaman yang diubah di sini tidak ditimpa: ditandai bentrok, Administrator yang memilih.
 * - Dihapus di sumber -> masuk Sampah di sini (bisa dipulihkan).
 * - Kemajuan disimpan per halaman, jadi proses yang terputus dilanjutkan berikutnya.
 */
class WikiSinkron
{
    private const MAKS_FILE = 60 * 1024 * 1024;

    private string $dasar;
    private string $host;
    private string $token;
    private array $peta = [];
    private array $slug = ['rak' => [], 'buku' => [], 'bab' => [], 'halaman' => []];
    private array $gagalGambar = [];
    private $catat;
    private bool $pertama = false;
    public array $hasil = ['baru' => 0, 'ubah' => 0, 'hapus' => 0, 'bentrok' => 0, 'sisa' => 0, 'total' => 0, 'peringatan' => []];

    public function __construct(private WikiData $wiki, ?callable $catat = null)
    {
        $this->dasar = config('wiki.url');
        $this->host  = strtolower((string) parse_url($this->dasar, PHP_URL_HOST));
        $this->token = config('wiki.token_id') . ':' . config('wiki.token_secret');
        $this->catat = $catat ?? static fn (string $s) => null;
    }

    public static function terpasang(): bool
    {
        return config('wiki.token_id') !== '' && config('wiki.token_secret') !== '';
    }

    /** Jalankan wiki:sinkron sebagai proses terpisah bila sudah waktunya (dipanggil pantau:jaringan). */
    public static function bangunkan(): void
    {
        $php = config('pemantauan.php');
        if (! self::terpasang() || PHP_OS_FAMILY !== 'Windows' || ! is_file($php) || ! self::jatuhTempo()) {
            return;
        }
        pclose(popen(sprintf('start "" /B "%s" "%s" wiki:sinkron > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }

    /** Percobaan terakhir, berhasil atau gagal, sudah lewat WIKI_MENIT menit. Sekaligus mencatat percobaan ini. */
    private static function jatuhTempo(): bool
    {
        $wiki = new WikiData(0, true);
        $kini = $wiki->now();
        $batas = date('Y-m-d H:i:s', strtotime($kini) - config('wiki.menit') * 60);
        if (max($wiki->atur('sinkron_akhir') ?? '', $wiki->atur('sinkron_coba') ?? '') > $batas) {
            return false;
        }
        $wiki->simpanAtur('sinkron_coba', $kini);

        return true;
    }

    /** Perintah cron untuk server ini, tanpa jadwalnya; null di Windows (dijalankan pantau:jaringan) */
    public static function perintahCron(): ?string
    {
        // satu perintah saja: banyak panel hosting menolak cd, && dan >
        // PHP_BINDIR = folder PHP yang sedang dipakai web, supaya cron tidak memakai versi PHP lain
        return PHP_OS_FAMILY === 'Windows' ? null
            : PHP_BINDIR . '/php ' . base_path('artisan') . ' wiki:sinkron';
    }

    /** Asal sebuah item: ['url' => ..., 'oleh' => ..., 'bentrok' => 0|1] atau null bila dibuat di sini */
    public static function asal(WikiData $wiki, array $item): ?array
    {
        return $wiki->db->table('d_wiki_sinkron')->where('lokal_id', $item['id'])->like('kunci', $item['tipe'] . ':', 'after')->get()->getRowArray();
    }

    /**
     * @param int|null $batasDetik berhenti setelah sekian detik (dipakai tombol di browser); sisanya dilanjutkan pemanggilan berikutnya
     */
    public function jalankan(?int $batasDetik = null): array
    {
        if (! self::terpasang()) {
            throw new \RuntimeException('Token API wiki belum diisi di web/.env (WIKI_TOKEN_ID dan WIKI_TOKEN_SECRET).');
        }
        // satu proses saja: jadwal otomatis dan tombol tidak boleh berjalan bersamaan
        $kunci = fopen(storage_path('framework/wiki-sinkron.lock'), 'c');
        if (! $kunci || ! flock($kunci, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException('Sinkron lain masih berjalan. Coba lagi sebentar.');
        }
        $awal = DB::transactionLevel();
        try {
            $this->proses($batasDetik ? microtime(true) + $batasDetik : null);
            $this->wiki->simpanAtur('sinkron_galat', '');
            if (! $this->hasil['sisa']) {
                $this->wiki->simpanAtur('sinkron_akhir', $this->wiki->now());
            }
        } catch (\Throwable $e) {
            DB::rollBack($awal);
            $this->wiki->simpanAtur('sinkron_galat', $this->wiki->now() . ' ' . $e->getMessage());
            throw $e;
        } finally {
            flock($kunci, LOCK_UN);
            fclose($kunci);
        }

        return $this->hasil;
    }

    private function proses(?float $batas): void
    {
        foreach ($this->wiki->db->table('d_wiki_sinkron')->get()->getResultArray() as $r) {
            $this->peta[$r['kunci']] = $r;
        }
        $this->pertama = $this->wiki->atur('sinkron_akhir') === null;

        // ---- Daftar isi sumber
        $rak  = $this->daftar('shelves');
        $buku = $this->daftar('books');
        $bab  = $this->daftar('chapters');
        $hal  = array_filter($this->daftar('pages'), static fn ($p) => empty($p['draft']));
        $lamp = [];
        foreach ($this->daftar('attachments') as $a) {
            $lamp[(int) $a['uploaded_to']][] = $a;
        }
        $slugBuku = array_column($buku, 'slug', 'id');
        foreach ($rak as $r) {
            $this->slug['rak'][$r['slug']] = $r['id'];
        }
        foreach ($buku as $b) {
            $this->slug['buku'][$b['slug']] = $b['id'];
        }
        foreach ($bab as $c) {
            $this->slug['bab'][($slugBuku[$c['book_id']] ?? '') . '/' . $c['slug']] = $c['id'];
        }
        foreach ($hal as $p) {
            $this->slug['halaman'][($slugBuku[$p['book_id']] ?? '') . '/' . $p['slug']] = $p['id'];
        }

        // ---- Buku & bab
        foreach ($buku as $b) {
            $this->wadah('buku', $b, '/books/' . $b['slug'], []);
        }
        foreach ($bab as $c) {
            if ($bid = $this->lokal('buku', (int) $c['book_id'])) {
                $this->wadah('bab', $c, '/books/' . ($slugBuku[$c['book_id']] ?? '') . '/chapter/' . $c['slug'], ['buku_id' => $bid, 'urutan' => (int) $c['priority']]);
            }
        }

        // ---- Halaman: kerangka dulu, supaya tautan antar halaman langsung tersambung
        $perlu = [];
        foreach ($hal as $p) {
            $bid = $this->lokal('buku', (int) $p['book_id']);
            if (! $bid) {
                continue;
            }
            $letak = ['buku_id' => $bid, 'bab_id' => empty($p['chapter_id']) ? null : $this->lokal('bab', (int) $p['chapter_id']), 'urutan' => (int) $p['priority']];
            $k     = 'halaman:' . $p['id'];
            if (! isset($this->peta[$k])) {
                $id = $this->wiki->buat($letak + ['tipe' => 'halaman', 'judul' => mb_substr($p['name'], 0, 255)] + $this->tanggal($p));
                $this->pasang($k, $id, ['url' => $this->dasar . '/books/' . ($slugBuku[$p['book_id']] ?? '') . '/page/' . $p['slug']]);
                $perlu[] = $p;
                continue;
            }
            $h = $this->wiki->ambil((int) $this->peta[$k]['lokal_id']);
            if (! $h) {
                continue; // dihapus di sini: jangan dimunculkan lagi
            }
            $beda = array_filter($letak, static fn ($v, $x) => (string) $h[$x] !== (string) $v, ARRAY_FILTER_USE_BOTH);
            if ($beda && $this->peta[$k]['versi'] !== $this->versi($p, $lamp)) {
                $this->wiki->ubah((int) $h['id'], $beda, false);
            }
            if ($this->peta[$k]['versi'] !== $this->versi($p, $lamp)) {
                $perlu[] = $p;
            }
        }

        // ---- Rak (isi rak bisa berubah tanpa mengubah updated_at, jadi selalu dibaca)
        foreach ($rak as $r) {
            $id = $this->wadah('rak', $r, '/shelves/' . $r['slug'], []);
            if (! $id) {
                continue;
            }
            $d    = $this->api('shelves/' . $r['id']);
            $ids  = array_values(array_filter(array_map(fn ($b) => $this->lokal('buku', (int) $b['id']), $d['books'] ?? [])));
            $kini = array_map('intval', array_column($this->wiki->db->table('d_wiki_rak_buku')->where('rak_id', $id)->orderBy('urutan')->get()->getResultArray(), 'buku_id'));
            // buku yang ditambahkan sendiri di sini tetap di rak
            $dariWiki = array_map(static fn ($x) => (int) $x['lokal_id'], array_filter($this->peta, static fn ($x) => str_starts_with($x['kunci'], 'buku:')));
            $ids      = array_merge($ids, array_values(array_diff($kini, $dariWiki)));
            if ($ids !== $kini) {
                $this->wiki->aturRakBuku($id, $ids);
            }
        }

        // ---- Isi halaman yang baru / berubah
        $this->hasil['total'] = count($perlu);
        foreach (array_values($perlu) as $n => $p) {
            if ($batas && microtime(true) > $batas && $n > 0) {
                $this->hasil['sisa'] = count($perlu) - $n;

                return;
            }
            $this->isiHalaman($p, $lamp[(int) $p['id']] ?? [], $this->versi($p, $lamp));
        }

        $this->hapusYangHilang(['rak' => $rak, 'buku' => $buku, 'bab' => $bab, 'halaman' => $hal]);

        $h = $this->hasil;
        if ($h['baru'] + $h['ubah'] + $h['hapus']) {
            $this->wiki->aktivitas('sinkron', [], "{$h['baru']} halaman baru, {$h['ubah']} diperbarui, {$h['hapus']} dihapus");
        }
    }

    /** Lampiran tidak mengubah updated_at halamannya, jadi ikut dihitung */
    private function versi(array $p, array $lamp): string
    {
        $l = $lamp[(int) $p['id']] ?? [];

        return $p['updated_at'] . ($l ? '|' . md5(json_encode(array_map(static fn ($a) => [$a['id'], $a['name'], $a['updated_at']], $l))) : '');
    }

    private function lokal(string $tipe, int $sumberId): ?int
    {
        $r = $this->peta[$tipe . ':' . $sumberId] ?? null;

        return $r ? (int) $r['lokal_id'] : null;
    }

    private function pasang(string $kunci, int $lokalId, array $data = []): void
    {
        $r = $data + ($this->peta[$kunci] ?? ['versi' => '', 'revisi' => 0, 'bentrok' => 0, 'url' => null, 'oleh' => null]);
        $r = ['kunci' => $kunci, 'lokal_id' => $lokalId] + $r;
        $this->wiki->db->table('d_wiki_sinkron')->replace($r);
        $this->peta[$kunci] = $r;
    }

    private function tanggal(array $d): array
    {
        $wib = static fn ($t) => (new \DateTime((string) $t))->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d H:i:s');

        return ['created_at' => $wib($d['created_at']), 'updated_at' => $wib($d['updated_at'])];
    }

    /** Rak, buku, bab: nama, deskripsi, sampul, tag */
    private function wadah(string $tipe, array $d, string $jalur, array $letak): ?int
    {
        $k = $tipe . ':' . $d['id'];
        $r = $this->peta[$k] ?? null;
        if ($r && ! $this->wiki->ambil((int) $r['lokal_id'])) {
            return null;
        }
        if ($r && $r['versi'] === $d['updated_at']) {
            return (int) $r['lokal_id'];
        }
        $rinci = $this->api(['rak' => 'shelves/', 'buku' => 'books/', 'bab' => 'chapters/'][$tipe] . $d['id']);
        $data  = $letak + ['judul' => mb_substr($d['name'], 0, 255), 'deskripsi' => trim((string) ($rinci['description'] ?? '')) ?: null] + $this->tanggal($d);
        if ($tipe !== 'bab') {
            $url = $rinci['cover']['url'] ?? null;
            $data['sampul_id'] = $url ? $this->gambar($url, 'sampul', null) : null;
        }
        if ($r) {
            $id = (int) $r['lokal_id'];
            $this->wiki->ubah($id, $data, false);
        } else {
            $id = $this->wiki->buat($data + ['tipe' => $tipe]);
        }
        $this->tag($id, $rinci);
        $this->pasang($k, $id, ['versi' => $d['updated_at'], 'url' => $this->dasar . $jalur, 'oleh' => $rinci['updated_by']['name'] ?? null]);

        return $id;
    }

    private function tag(int $id, array $d): void
    {
        $this->wiki->simpanTag($id, array_map(static fn ($t) => ['nama' => (string) $t['name'], 'nilai' => (string) ($t['value'] ?? '')], $d['tags'] ?? []));
    }

    private function isiHalaman(array $p, array $lampiran, string $versi): void
    {
        $k     = 'halaman:' . $p['id'];
        $r     = $this->peta[$k];
        $id    = (int) $r['lokal_id'];
        $lokal = $this->wiki->ambil($id);
        $baru  = $r['versi'] === '' && (int) $lokal['jml_revisi'] === 0;
        if ((int) $lokal['jml_revisi'] !== (int) $r['revisi']) {
            if (! $r['bentrok']) {
                $this->pasang($k, $id, ['bentrok' => 1]);
            }
            $this->hasil['bentrok']++;
            ($this->catat)('Bentrok (diubah juga di sini), dilewati: ' . $p['name']);

            return;
        }

        $d = $this->api('pages/' . $p['id']);
        $this->lampiran($id, $lampiran);
        $html = $this->ubahTautan((string) ($d['raw_html'] ?? $d['html'] ?? ''), $id);
        $md   = ($d['editor'] ?? '') === 'markdown' && trim((string) ($d['markdown'] ?? '')) !== '' ? $this->ubahTautan((string) $d['markdown'], $id) : null;
        $oleh = $d['updated_by']['name'] ?? null;

        $this->wiki->db->transStart(); // isi & catatan versinya harus tersimpan bersama
        $this->wiki->simpanIsi($id, mb_substr($d['name'], 0, 255), $html, $md, $md !== null ? 'markdown' : 'wysiwyg', 'Disinkron dari ' . $this->host . ($oleh ? ', diubah ' . $oleh : ''), ['template' => empty($d['template']) ? 0 : 1]);
        $this->wiki->ubah($id, $this->tanggal($p), false);
        $this->tag($id, $d);
        $kini = $this->wiki->ambil($id);
        $this->pasang($k, $id, [
            'versi' => $versi, 'revisi' => (int) $kini['jml_revisi'], 'bentrok' => 0, 'oleh' => $oleh ? mb_substr($oleh, 0, 150) : null,
            'url' => $this->dasar . '/books/' . ($p['book_slug'] ?? '') . '/page/' . $p['slug'],
        ]);
        $this->wiki->db->transComplete();
        $this->hasil[$baru ? 'baru' : 'ubah']++;
        if (! $this->pertama) {
            $this->wiki->beritahu($baru ? 'baru' : 'pembaruan', $kini);
        }
        ($this->catat)(($baru ? 'Baru: ' : 'Diperbarui: ') . $p['name']);
    }

    private function lampiran(int $halamanId, array $daftar): void
    {
        $ada = [];
        foreach ($daftar as $a) {
            $k     = 'lampiran:' . $a['id'];
            $ada[] = $k;
            $versi = $a['updated_at'] . '|' . $halamanId;
            if (($this->peta[$k]['versi'] ?? '') === $versi) {
                continue;
            }
            $d    = $this->api('attachments/' . $a['id']);
            $link = null;
            $file = null;
            $isi  = '';
            if (! empty($a['external'])) {
                $link = WikiHtml::amanUrl((string) $d['content']);
                if (! $link) {
                    continue;
                }
            } else {
                $isi  = (string) base64_decode((string) $d['content'], true);
                $file = bin2hex(random_bytes(16)) . '.bin';
                file_put_contents(WikiData::folder('lampiran') . $file, $isi);
            }
            $nama = (string) $a['name'];
            $ext  = (string) ($a['extension'] ?? '');
            if ($file && $ext !== '' && ! str_ends_with(strtolower($nama), '.' . strtolower($ext))) {
                $nama .= '.' . $ext;
            }
            $this->buangLampiran($k);
            $this->pasang($k, $this->wiki->tambahLampiran($halamanId, $nama, $file, $link, strlen($isi)), ['versi' => $versi]);
        }
        foreach ($this->peta as $k => $r) {
            if (str_starts_with($k, 'lampiran:') && ! in_array($k, $ada, true) && str_ends_with($r['versi'], '|' . $halamanId)) {
                $this->buangLampiran($k);
                $this->lepas($k);
            }
        }
    }

    private function buangLampiran(string $k): void
    {
        $l = isset($this->peta[$k]) ? $this->wiki->db->table('d_wiki_lampiran')->where('id', $this->peta[$k]['lokal_id'])->get()->getRowArray() : null;
        if ($l) {
            $this->wiki->hapusLampiran($l);
        }
    }

    private function lepas(string $k): void
    {
        $this->wiki->db->table('d_wiki_sinkron')->where('kunci', $k)->delete();
        unset($this->peta[$k]);
    }

    /** Alamat wiki sumber (http maupun https) di isi halaman -> alamat di aplikasi ini; gambarnya ikut diunduh */
    private function ubahTautan(string $s, int $halamanId): string
    {
        $s = preg_replace_callback('~https?://' . preg_quote($this->host, '~') . '(?::\d+)?(/[^\s"\'<>()]*)~i', function ($m) use ($halamanId) {
            $url   = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            $jalur = rawurldecode((string) parse_url($url, PHP_URL_PATH));
            $jkr   = parse_url($url, PHP_URL_FRAGMENT);
            $jkr   = $jkr && preg_match('~^[\w%-]+$~', $jkr) ? '#' . $jkr : '';
            if (str_starts_with($jalur, '/uploads/images/')) {
                $g = $this->gambar($url, str_contains($jalur, '/drawio/') ? 'drawio' : 'gambar', $halamanId);

                return $g ? 'wiki://gambar/' . $g : $m[0];
            }
            $ke = null;
            if (preg_match('~^/link/(\d+)~', $jalur, $x)) {
                $ke = ['halaman', (int) $x[1]];
            } elseif (preg_match('~^/attachments/(\d+)~', $jalur, $x)) {
                $ke = ['lampiran', (int) $x[1]];
            } elseif (preg_match('~^/books/([^/]+)/(page|chapter)/([^/]+)/?$~', $jalur, $x)) {
                $t  = $x[2] === 'page' ? 'halaman' : 'bab';
                $ke = [$t, $this->slug[$t][$x[1] . '/' . $x[3]] ?? 0];
            } elseif (preg_match('~^/(books|shelves)/([^/]+)/?$~', $jalur, $x)) {
                $t  = $x[1] === 'books' ? 'buku' : 'rak';
                $ke = [$t, $this->slug[$t][$x[2]] ?? 0];
            }
            $id = $ke ? $this->lokal($ke[0], (int) $ke[1]) : null;

            return $id ? 'wiki://' . $ke[0] . '/' . $id . $jkr : $m[0];
        }, $s) ?? $s;

        return preg_replace_callback('~\{\{@\s*(\d+)~', fn ($m) => '{{@' . ($this->lokal('halaman', (int) $m[1]) ?? 0), $s) ?? $s;
    }

    /** Unduh gambar sekali saja; versi kecil (scaled-/thumbs-) memakai file aslinya */
    private function gambar(string $url, string $jenis, ?int $halamanId): ?int
    {
        $jalur = (string) parse_url($url, PHP_URL_PATH);
        if (! str_starts_with($jalur, '/uploads/images/') || str_contains($jalur, '..')) {
            return null;
        }
        $asli = preg_replace('~/(scaled|thumbs)-[^/]*/~', '/', $jalur);
        $k    = 'gambar:' . md5($asli);
        if (isset($this->peta[$k]) && $this->wiki->gambar((int) $this->peta[$k]['lokal_id'])) {
            return (int) $this->peta[$k]['lokal_id'];
        }
        if (isset($this->gagalGambar[$k])) {
            return null;
        }
        foreach (array_unique([$asli, $jalur]) as $j) {
            // alamat file apa adanya, hanya karakter yang tidak sah di URL yang di-encode
            $j = implode('/', array_map(static fn ($x) => rawurlencode(rawurldecode($x)), explode('/', $j)));
            [$kode, $isi] = $this->unduh($this->dasar . $j, []);
            $id = $kode === 200 ? $this->wiki->simpanGambar($isi, '', rawurldecode(basename($asli)), $jenis, $halamanId) : null;
            if ($id) {
                $this->pasang($k, $id, ['versi' => 'ok']);

                return $id;
            }
        }
        $this->gagalGambar[$k] = true;
        $this->hasil['peringatan'][] = 'Gambar tidak bisa diambil: ' . basename($asli);

        return null;
    }

    private function hapusYangHilang(array $sumber): void
    {
        $hilang = [];
        $punya  = 0;
        foreach (['halaman', 'bab', 'buku', 'rak'] as $tipe) {
            $ada = array_flip(array_map(static fn ($x) => $tipe . ':' . $x['id'], $sumber[$tipe]));
            foreach ($this->peta as $k => $r) {
                if (str_starts_with($k, $tipe . ':')) {
                    $punya++;
                    if (! isset($ada[$k])) {
                        $hilang[$k] = $r;
                    }
                }
            }
        }
        // hak token berkurang terlihat sama seperti "dihapus": jangan mengosongkan wiki karena itu
        if (count($hilang) > 5 && count($hilang) > $punya * 0.3) {
            $this->hasil['peringatan'][] = count($hilang) . ' isi tidak lagi terlihat di wiki sumber. Tidak dihapus otomatis karena terlalu banyak; periksa izin akun pemilik token.';

            return;
        }
        foreach ($hilang as $k => $r) {
            $i = $this->wiki->ambil((int) $r['lokal_id']);
            if ($i) {
                $asing = $i['tipe'] === 'halaman' ? (int) $i['jml_revisi'] !== (int) $r['revisi'] : $this->adaIsiSendiri($i);
                if (! $asing) {
                    $this->wiki->keSampah($i);
                    $this->hasil['hapus']++;
                    ($this->catat)('Dihapus di sumber, masuk Sampah: ' . $i['judul']);
                }
            }
            $this->lepas($k);
        }
    }

    /** Buku / bab masih berisi halaman lain (dibuat atau diubah di sini)? */
    private function adaIsiSendiri(array $i): bool
    {
        return in_array($i['tipe'], ['buku', 'bab'], true)
            && $this->wiki->db->table('d_wiki')->where($i['tipe'] . '_id', $i['id'])->where('deleted_at', null)->countAllResults() > 0;
    }

    /** Halaman bentrok: pakai versi wiki sumber (versi di sini tetap ada di Revisi) */
    public static function pakaiSumber(WikiData $wiki, array $halaman): void
    {
        $wiki->db->table('d_wiki_sinkron')->where('lokal_id', $halaman['id'])->like('kunci', 'halaman:', 'after')
            ->update(['versi' => 'ulang', 'revisi' => (int) $halaman['jml_revisi'], 'bentrok' => 0]);
    }

    // ------------------------------------------------------------------ HTTP

    private function daftar(string $jenis): array
    {
        $out = [];
        do {
            $r   = $this->api($jenis . '?count=500&offset=' . count($out) . '&sort=%2Bid');
            $out = array_merge($out, $r['data'] ?? []);
        } while (($r['data'] ?? []) && count($out) < (int) ($r['total'] ?? 0));

        return $out;
    }

    private function api(string $jalur): array
    {
        for ($coba = 1; ; $coba++) {
            [$kode, $isi, $tunggu] = $this->unduh($this->dasar . '/api/' . $jalur, ['Authorization' => 'Token ' . $this->token, 'Accept' => 'application/json']);
            if ($kode === 200 && is_array($j = json_decode($isi, true))) {
                return $j;
            }
            if ($kode === 401 || $kode === 403) {
                throw new \RuntimeException('Token API ditolak wiki (' . $kode . '). Periksa WIKI_TOKEN_ID / WIKI_TOKEN_SECRET, masa berlakunya, dan izin "Access system API" pemiliknya.');
            }
            if ($coba >= 4) {
                throw new \RuntimeException('Wiki sumber tidak bisa dibaca: ' . strtok($jalur, '?') . ' (' . ($kode ?: $isi) . ').');
            }
            Sleep::sleep($kode === 429 ? min(60, max(1, $tunggu)) : $coba); // 429: batas 180 permintaan per menit
        }
    }

    /** @return array{0:int,1:string,2:int} kode HTTP, isi / pesan galat, Retry-After */
    private function unduh(string $url, array $header): array
    {
        try {
            $r = Http::withHeaders($header)->withoutRedirecting()->withUserAgent('WikiSync/1.0')->connectTimeout(10)->timeout(120) // tanpa redirect: token tidak boleh terbawa ke alamat lain
                ->withOptions(['progress' => static function ($total, $diterima) {
                    if ($diterima > self::MAKS_FILE * 1.4) {
                        throw new \RuntimeException('terlalu besar');
                    }
                }])->get($url);
        } catch (\Throwable $e) {
            return [0, $e->getMessage(), 0];
        }

        return [$r->status(), $r->body(), (int) $r->header('Retry-After')];
    }
}
