<?php

namespace App\Services\Wiki;

use App\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/fungsi.php';

/**
 * Lapisan data Wiki JWI: isi (rak/buku/bab/halaman), izin per item, revisi, tag, gambar,
 * aktivitas, notifikasi, dan sampah.
 * Kodenya sama dengan app/Libraries/WikiData.php di portal-toko3; query-nya lewat Basis dan Tabel.
 *
 * Siapa boleh membuka Wiki diatur di Hak Akses (menu Wiki JWI). Di dalam wiki, semua akun boleh
 * melihat & mengubah, kecuali item yang diberi izin khusus (tabel d_wiki_izin).
 */
class WikiData
{
    public const TIPE = [
        'rak'     => ['Rak', 'ti-books'],
        'buku'    => ['Buku', 'ti-book-2'],
        'bab'     => ['Bab', 'ti-bookmarks'],
        'halaman' => ['Halaman', 'ti-file-text'],
    ];

    public const PANTAU = [
        'abaikan'   => ['Abaikan', 'Tidak menerima notifikasi apa pun'],
        'baru'      => ['Halaman Baru', 'Notifikasi saat ada halaman baru'],
        'pembaruan' => ['Semua Perubahan Halaman', 'Notifikasi halaman baru & halaman diubah'],
        'komentar'  => ['Perubahan & Komentar', 'Notifikasi halaman baru, perubahan, dan komentar'],
    ];

    /** Kolom ringan (tanpa isi) untuk daftar */
    public const KOLOM = 'id, tipe, buku_id, bab_id, judul, deskripsi, sampul_id, urutan, editor, template, template_id, jml_revisi, '
        . 'pemilik_id, created_by, updated_by, created_at, updated_at, deleted_at, deleted_by, hapus_id';

    private const MAKS_REVISI = 100;

    public Basis $db;
    private int $userId;
    private int $roleId = 0;
    private bool $admin;
    private ?array $izin = null;
    private ?array $users = null;
    private array $cache = [];

    public function __construct(?int $userId = null, ?bool $admin = null)
    {
        $this->db     = new Basis();
        $this->userId = $userId ?? (int) auth()->id();
        $this->admin  = $admin ?? (bool) auth()->user()?->isAdmin();
        if ($this->userId) {
            $this->roleId = (int) User::whereKey($this->userId)->value('role_id');
        }
    }

    public static function folder(string $sub): string
    {
        $dir = storage_path('app/private/wiki/' . $sub . '/');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function namaUser($id): string
    {
        $this->users ??= User::orderBy('id')->pluck('name', 'id')->all();

        return $id ? ($this->users[$id] ?? 'Akun dihapus') : 'Sistem';
    }

    public function semuaUser(): array
    {
        $this->namaUser(0) && $this->namaUser(-1);

        return $this->users ?? [];
    }

    // ------------------------------------------------------------------ Pengaturan

    public function atur(string $kunci, ?string $default = null): ?string
    {
        return $this->db->table('d_wiki_pengaturan')->where('kunci', $kunci)->get()->getRowArray()['nilai'] ?? $default;
    }

    public function simpanAtur(string $kunci, string $nilai): void
    {
        $this->db->table('d_wiki_pengaturan')->replace(['kunci' => $kunci, 'nilai' => $nilai]);
    }

    // ------------------------------------------------------------------ Izin

    /** Aturan izin yang berlaku untuk item: aturannya sendiri, lalu bab, lalu buku. null = tidak dibatasi. */
    public function aturanIzin(array $item): ?array
    {
        if ($this->izin === null) {
            $this->izin = [];
            foreach ($this->db->table('d_wiki_izin')->get()->getResultArray() as $r) {
                $this->izin[(int) $r['item_id']][(int) $r['role_id']] = $r;
            }
        }

        foreach ([$item['id'] ?? 0, $item['bab_id'] ?? 0, $item['buku_id'] ?? 0] as $id) {
            if ($id && isset($this->izin[(int) $id])) {
                return $this->izin[(int) $id];
            }
        }

        return null;
    }

    /** $aksi: lihat | buat | ubah | hapus */
    public function boleh(?array $item, string $aksi = 'lihat'): bool
    {
        if (! $item) {
            return false;
        }
        if ($this->admin || ($this->userId && (int) $item['pemilik_id'] === $this->userId)) {
            return true;
        }
        $aturan = $this->aturanIzin($item);
        if ($aturan === null) {
            return true;
        }
        $baris = $aturan[$this->roleId] ?? $aturan[0] ?? null;

        // tanpa izin lihat, aksi lain juga tidak boleh
        return $baris && (int) $baris['lihat'] === 1 && (int) $baris[$aksi] === 1;
    }

    /** Mengubah izin: Administrator atau pemilik item */
    public function bolehAturIzin(array $item): bool
    {
        return $this->admin || (int) $item['pemilik_id'] === $this->userId;
    }

    public function saring(array $items): array
    {
        return array_values(array_filter($items, fn ($i) => $this->boleh($i)));
    }

    public function simpanIzin(int $id, array $baris): void
    {
        $this->db->transStart();
        $this->db->table('d_wiki_izin')->where('item_id', $id)->delete();
        foreach ($baris as $b) {
            $this->db->table('d_wiki_izin')->insert(['item_id' => $id] + $b);
        }
        $this->db->transComplete();
        $this->izin = null;
    }

    // ------------------------------------------------------------------ Baca

    public function ambil(int $id, bool $lengkap = false, bool $terhapus = false): ?array
    {
        $q = $this->db->table('d_wiki')->select($lengkap ? '*' : self::KOLOM)->where('id', $id);
        if (! $terhapus) {
            $q->where('deleted_at', null);
        }

        return $q->get()->getRowArray();
    }

    /** Jumlah halaman per buku: [buku_id => n] */
    public function jumlahHalaman(): array
    {
        return array_map('intval', array_column($this->db->table('d_wiki')->select('buku_id, COUNT(*) AS n')->where(['tipe' => 'halaman', 'deleted_at' => null])
            ->groupBy('buku_id')->get()->getResultArray(), 'n', 'buku_id'));
    }

    /** Judul induk untuk breadcrumb (disimpan sementara) */
    public function induk(?int $id): ?array
    {
        if (! $id) {
            return null;
        }

        return $this->cache[$id] ??= $this->ambil($id);
    }

    public function daftar(string $tipe, string $urut = 'judul', string $arah = 'asc'): array
    {
        $urut = in_array($urut, ['judul', 'created_at', 'updated_at'], true) ? $urut : 'judul';

        return $this->saring($this->db->table('d_wiki')->select(self::KOLOM)
            ->where('tipe', $tipe)->where('deleted_at', null)
            ->orderBy($urut, $arah === 'desc' ? 'DESC' : 'ASC')->orderBy('id')->get()->getResultArray());
    }

    public function bukuDiRak(int $rakId): array
    {
        return $this->saring($this->db->table('d_wiki_rak_buku rb')
            ->select('w.' . str_replace(', ', ', w.', self::KOLOM), false)->join('d_wiki w', 'w.id = rb.buku_id')
            ->where('rb.rak_id', $rakId)->where('w.deleted_at', null)->orderBy('rb.urutan')->orderBy('w.judul')->get()->getResultArray());
    }

    public function rakDariBuku(int $bukuId): array
    {
        return $this->saring($this->db->table('d_wiki_rak_buku rb')
            ->select('w.' . str_replace(', ', ', w.', self::KOLOM), false)->join('d_wiki w', 'w.id = rb.rak_id')
            ->where('rb.buku_id', $bukuId)->where('w.deleted_at', null)->orderBy('w.judul')->get()->getResultArray());
    }

    /** Isi buku berurutan: bab (dengan kunci 'halaman') dan halaman lepas */
    public function isiBuku(int $bukuId, bool $cuplikan = false): array
    {
        $kolom = self::KOLOM . ($cuplikan ? ', SUBSTR(teks, 1, 220) AS cuplikan' : '');
        $semua = $this->saring($this->db->table('d_wiki')->select($kolom, false)
            ->whereIn('tipe', ['bab', 'halaman'])->where('buku_id', $bukuId)->where('deleted_at', null)
            ->orderBy('urutan')->orderBy('id')->get()->getResultArray());

        $bab = $out = [];
        foreach ($semua as $i) {
            if ($i['tipe'] === 'bab') {
                $bab[$i['id']] = true;
            }
        }
        $anak = [];
        foreach ($semua as $i) {
            if ($i['tipe'] === 'halaman' && $i['bab_id'] && isset($bab[$i['bab_id']])) {
                $anak[$i['bab_id']][] = $i;
            } else {
                $out[] = $i;
            }
        }
        foreach ($out as &$o) {
            if ($o['tipe'] === 'bab') {
                $o['halaman'] = $anak[$o['id']] ?? [];
            }
        }

        return $out;
    }

    /** Isi buku diratakan, untuk tombol Sebelumnya / Berikutnya */
    public static function ratakan(array $isi): array
    {
        $out = [];
        foreach ($isi as $i) {
            $out[] = $i;
            foreach ($i['halaman'] ?? [] as $h) {
                $out[] = $h;
            }
        }

        return $out;
    }

    public function terbaru(int $jumlah = 10, int $lewati = 0, ?string $tipe = 'halaman'): array
    {
        $q = $this->db->table('d_wiki')->select(self::KOLOM)->where('deleted_at', null);
        if ($tipe) {
            $q->where('tipe', $tipe);
        }

        return array_slice($this->saring($q->orderBy('updated_at', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray()), $lewati, $jumlah);
    }

    private function daftarDari(string $tabel, string $urut, int $jumlah, ?string $tipe = null, bool $semuaUser = false): array
    {
        $q = $this->db->table($tabel . ' x')->select('w.' . str_replace(', ', ', w.', self::KOLOM), false)
            ->join('d_wiki w', 'w.id = x.item_id')->where('w.deleted_at', null);
        if (! $semuaUser) {
            $q->where('x.user_id', $this->userId);
        }
        if ($tipe) {
            $q->where('w.tipe', $tipe);
        }

        return array_slice($this->saring($q->groupBy('w.' . str_replace(', ', ', w.', self::KOLOM))->orderBy($urut, 'DESC', false)->limit($jumlah * 5)->get()->getResultArray()), 0, $jumlah);
    }

    public function terakhirDilihat(int $jumlah = 10, ?string $tipe = null): array
    {
        return $this->daftarDari('d_wiki_dilihat', 'MAX(x.terakhir)', $jumlah, $tipe);
    }

    public function populer(int $jumlah = 5, ?string $tipe = null): array
    {
        return $this->daftarDari('d_wiki_dilihat', 'SUM(x.jumlah)', $jumlah, $tipe, true);
    }

    public function favorit(int $jumlah = 100): array
    {
        return $this->daftarDari('d_wiki_favorit', 'MAX(x.created_at)', $jumlah);
    }

    public function catatDilihat(int $id): void
    {
        DB::table('d_wiki_dilihat')->upsert(
            [['user_id' => $this->userId, 'item_id' => $id, 'jumlah' => 1, 'terakhir' => $this->now()]],
            ['user_id', 'item_id'],
            ['jumlah' => DB::raw('jumlah + 1'), 'terakhir' => $this->now()]
        );
    }

    // ------------------------------------------------------------------ Tag

    public function tag(int $id): array
    {
        return $this->db->table('d_wiki_tag')->where('item_id', $id)->orderBy('urutan')->get()->getResultArray();
    }

    /** @param list<array{nama:string,nilai:string}> $tag */
    public function simpanTag(int $id, array $tag): void
    {
        $this->db->table('d_wiki_tag')->where('item_id', $id)->delete();
        $n = 0;
        foreach ($tag as $t) {
            $nama = mb_substr(trim((string) ($t['nama'] ?? '')), 0, 100);
            if ($nama !== '') {
                $this->db->table('d_wiki_tag')->insert([
                    'item_id' => $id, 'nama' => $nama, 'nilai' => mb_substr(trim((string) ($t['nilai'] ?? '')), 0, 100), 'urutan' => $n++,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------ Tulis

    public function now(): string
    {
        return (new \DateTime('now', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
    }

    public function buat(array $data): int
    {
        $now  = $this->now();
        $user = $this->userId ?: null;
        if (in_array($data['tipe'], ['bab', 'halaman'], true) && ! isset($data['urutan'])) {
            $data['urutan'] = 1 + (int) ($this->db->table('d_wiki')->selectMax('urutan')->where('buku_id', $data['buku_id'])->get()->getRowArray()['urutan'] ?? 0);
        }
        $this->db->table('d_wiki')->insert($data + [
            'pemilik_id' => $user, 'created_by' => $user, 'updated_by' => $user, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    public function ubah(int $id, array $data, bool $sentuh = true): void
    {
        if ($sentuh) {
            $data += ['updated_by' => $this->userId ?: null, 'updated_at' => $this->now()];
        }
        $this->db->table('d_wiki')->where('id', $id)->update($data);
        unset($this->cache[$id]);
    }

    /**
     * Isi halaman: dibersihkan, disimpan, dicatat sebagai revisi baru, referensi diperbarui.
     */
    public function simpanIsi(int $id, string $judul, string $html, ?string $markdown, string $editor, ?string $ringkasan = null, array $lain = []): void
    {
        $html = WikiHtml::bersihkan($html, fn ($biner, $mime) => $this->simpanGambar($biner, $mime, 'tempelan', 'gambar', $id));
        $editor   = $editor === 'markdown' ? 'markdown' : 'wysiwyg';
        $markdown = $editor === 'markdown' ? WikiHtml::simpanMarkdown((string) $markdown) : null;

        $this->db->transStart();
        $nomor = 1 + (int) ($this->db->table('d_wiki')->select('jml_revisi')->where('id', $id)->get()->getRowArray()['jml_revisi'] ?? 0);
        $this->ubah($id, $lain + [
            'judul' => $judul, 'html' => $html, 'markdown' => $markdown, 'teks' => WikiHtml::teks($html), 'editor' => $editor, 'jml_revisi' => $nomor,
        ]);
        $this->db->table('d_wiki_revisi')->insert([
            'halaman_id' => $id, 'nomor' => $nomor, 'judul' => $judul, 'html' => $html, 'markdown' => $markdown, 'editor' => $editor,
            'ringkasan' => $ringkasan ? mb_substr($ringkasan, 0, 180) : null, 'created_by' => $this->userId ?: null, 'created_at' => $this->now(),
        ]);
        $this->db->table('d_wiki_revisi')->where('halaman_id', $id)->where('nomor <=', $nomor - self::MAKS_REVISI)->delete();
        $this->simpanReferensi($id, $html);
        $this->db->transComplete();
    }

    public function simpanReferensi(int $id, string $html): void
    {
        $this->db->table('d_wiki_referensi')->where('dari_id', $id)->delete();
        $baris = [];
        foreach (WikiHtml::referensi($html) as $jenis => $ids) {
            foreach ($ids as $ke) {
                $baris[] = ['dari_id' => $id, 'ke_jenis' => $jenis, 'ke_id' => $ke];
            }
            if ($jenis === 'gambar' && $ids) {
                $this->db->table('d_wiki_gambar')->whereIn('id', $ids)->where('halaman_id', null)->update(['halaman_id' => $id]);
            }
        }
        if ($baris) {
            $this->db->table('d_wiki_referensi')->insertBatch($baris);
        }
    }

    /** Isi yang menautkan ke item ini */
    public function ditautkanDari(int $id): array
    {
        return $this->saring($this->db->table('d_wiki_referensi r')->select('w.' . str_replace(', ', ', w.', self::KOLOM), false)
            ->join('d_wiki w', 'w.id = r.dari_id')->where(['r.ke_jenis' => 'item', 'r.ke_id' => $id])->where('w.deleted_at', null)
            ->orderBy('w.judul')->get()->getResultArray());
    }

    public function aturRakBuku(int $rakId, array $bukuIds): void
    {
        $this->db->transStart();
        $this->db->table('d_wiki_rak_buku')->where('rak_id', $rakId)->delete();
        foreach (array_values(array_unique(array_filter(array_map('intval', $bukuIds)))) as $n => $b) {
            $this->db->table('d_wiki_rak_buku')->insert(['rak_id' => $rakId, 'buku_id' => $b, 'urutan' => $n]);
        }
        $this->db->transComplete();
    }

    // ------------------------------------------------------------------ Gambar

    public const MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function simpanGambar(string $biner, string $mime, string $nama, string $jenis = 'gambar', ?int $halamanId = null): ?int
    {
        // jenis file dibaca dari isinya, bukan dari nama / kiriman browser
        $info = @getimagesizefromstring($biner);
        $mime = $info['mime'] ?? '';
        if (! isset(self::MIME[$mime])) {
            return null;
        }
        $file = bin2hex(random_bytes(16)) . '.' . self::MIME[$mime];
        if (file_put_contents(self::folder('gambar') . $file, $biner) === false) {
            return null;
        }
        $this->db->table('d_wiki_gambar')->insert([
            'halaman_id' => $halamanId, 'jenis' => $jenis, 'nama' => mb_substr($nama, 0, 255) ?: 'gambar', 'file' => $file, 'mime' => $mime,
            'ukuran' => strlen($biner), 'created_by' => $this->userId ?: null, 'created_at' => $this->now(),
        ]);

        return (int) $this->db->insertID();
    }

    public function gambar(int $id): ?array
    {
        return $this->db->table('d_wiki_gambar')->where('id', $id)->get()->getRowArray();
    }

    /** Gambar hanya bisa dibuka oleh yang boleh melihat halaman / sampul yang memakainya */
    public function bolehGambar(array $g): bool
    {
        if ($this->admin || (int) $g['created_by'] === $this->userId) {
            return true;
        }
        $pemakai = $this->db->table('d_wiki_referensi')->select('dari_id')->where(['ke_jenis' => 'gambar', 'ke_id' => $g['id']])->get()->getResultArray();
        $ids     = array_column($pemakai, 'dari_id');
        if ($g['halaman_id']) {
            $ids[] = $g['halaman_id'];
        }
        $q = $this->db->table('d_wiki')->select(self::KOLOM)->where('deleted_at', null)->groupStart()->where('sampul_id', $g['id']);
        if ($ids) {
            $q->orWhereIn('id', $ids);
        }

        return $this->saring($q->groupEnd()->get()->getResultArray()) !== [];
    }

    public function hapusGambar(array $g): void
    {
        $this->db->table('d_wiki_gambar')->where('id', $g['id'])->delete();
        @unlink(self::folder('gambar') . basename($g['file']));
    }

    /** Gambar yang tidak dipakai di isi mana pun (termasuk revisi, draft, & sampul) dan lebih lama dari 1 hari */
    public function gambarTakTerpakai(bool $abaikanRevisi = false): array
    {
        $pakai = [];
        $kumpul = static function (?string $s) use (&$pakai) {
            if ($s && preg_match_all('~(?:wiki://|Wiki/)gambar/(\d+)~i', $s, $m)) {
                foreach ($m[1] as $id) {
                    $pakai[(int) $id] = true;
                }
            }
        };
        foreach ($abaikanRevisi ? ['d_wiki', 'd_wiki_draft'] : ['d_wiki', 'd_wiki_draft', 'd_wiki_revisi'] as $t) {
            $q = $this->db->table($t)->select('html, markdown')->like('html', 'gambar/')->orLike('markdown', 'gambar/');
            foreach ($q->baris() as $r) {
                $kumpul($r['html']);
                $kumpul($r['markdown']);
            }
        }
        foreach ($this->db->table('d_wiki')->select('sampul_id')->where('sampul_id IS NOT NULL')->get()->getResultArray() as $r) {
            $pakai[(int) $r['sampul_id']] = true;
        }
        $batas = date('Y-m-d H:i:s', strtotime($this->now()) - 86400);

        return array_values(array_filter(
            $this->db->table('d_wiki_gambar')->where('created_at <', $batas)->get()->getResultArray(),
            static fn ($g) => ! isset($pakai[(int) $g['id']])
        ));
    }

    // ------------------------------------------------------------------ Lampiran

    public function lampiran(int $halamanId): array
    {
        return $this->db->table('d_wiki_lampiran')->where('halaman_id', $halamanId)->orderBy('urutan')->orderBy('id')->get()->getResultArray();
    }

    public function tambahLampiran(int $halamanId, string $nama, ?string $file, ?string $link, int $ukuran = 0): int
    {
        $this->db->table('d_wiki_lampiran')->insert([
            'halaman_id' => $halamanId, 'nama' => mb_substr($nama, 0, 255), 'file' => $file, 'link' => $link, 'ukuran' => $ukuran,
            'created_by' => $this->userId ?: null, 'created_at' => $this->now(),
        ]);

        return (int) $this->db->insertID();
    }

    public function hapusLampiran(array $l): void
    {
        $this->db->table('d_wiki_lampiran')->where('id', $l['id'])->delete();
        if ($l['file']) {
            @unlink(self::folder('lampiran') . basename($l['file']));
        }
    }

    // ------------------------------------------------------------------ Aktivitas & notifikasi

    public function aktivitas(string $aksi, array $item, ?string $keterangan = null): void
    {
        $ip = app()->runningInConsole() ? null : request()->ip();
        $this->db->table('d_wiki_aktivitas')->insert([
            'user_id' => $this->userId ?: null, 'aksi' => $aksi, 'item_id' => $item['id'] ?? null, 'tipe' => $item['tipe'] ?? null,
            'judul' => mb_substr($keterangan ?? $item['judul'] ?? '', 0, 255), 'ip' => $ip, 'created_at' => $this->now(),
        ]);
    }

    public static function kalimat(string $aksi): string
    {
        return [
            'buat' => 'membuat', 'ubah' => 'mengubah', 'hapus' => 'menghapus', 'pulih' => 'memulihkan', 'pindah' => 'memindahkan',
            'urut' => 'mengurutkan isi', 'izin' => 'mengubah izin', 'komentar' => 'mengomentari', 'revisi' => 'memulihkan revisi',
            'hapus_revisi' => 'menghapus revisi', 'hapus_komentar' => 'menghapus komentar di', 'hapus_permanen' => 'menghapus permanen',
            'impor' => 'mengimpor', 'konversi' => 'mengonversi', 'buat_salin' => 'menyalin', 'atur' => 'mengubah pengaturan', 'bersih' => 'membersihkan gambar',
            'sinkron' => 'menyinkronkan',
        ][$aksi] ?? $aksi;
    }

    public function aktivitasTerbaru(int $jumlah = 10, ?array $item = null): array
    {
        $q = $this->db->table('d_wiki_aktivitas a')->select('a.*, w.id AS ada, w.buku_id, w.bab_id, w.pemilik_id, w.judul AS judul_kini', false)
            ->join('d_wiki w', 'w.id = a.item_id AND w.deleted_at IS NULL', 'left')
            ->whereNotIn('a.aksi', ['atur', 'bersih', 'hapus_permanen', 'izin', 'sinkron']);
        if ($item) {
            $q->groupStart()->where('a.item_id', $item['id']);
            if ($item['tipe'] === 'buku') {
                $q->orWhere('w.buku_id', $item['id']);
            } elseif ($item['tipe'] === 'bab') {
                $q->orWhere('w.bab_id', $item['id']);
            }
            $q->groupEnd();
        }
        $out = [];
        foreach ($q->orderBy('a.id', 'DESC')->limit($jumlah * 4)->get()->getResultArray() as $a) {
            // judul isi yang dibatasi / sudah dihapus tidak ditampilkan ke yang tidak berhak
            if ($a['ada'] ? $this->boleh(['id' => $a['ada']] + $a) : $this->admin) {
                $out[] = $a;
            }
        }

        return array_slice($out, 0, $jumlah);
    }

    public function levelPantau(int $itemId): ?string
    {
        return $this->db->table('d_wiki_pantau')->where(['user_id' => $this->userId, 'item_id' => $itemId])->get()->getRowArray()['level'] ?? null;
    }

    /** $jenis: baru | pembaruan | komentar */
    public function beritahu(string $jenis, array $halaman, ?int $balasUntuk = null): void
    {
        $urutan = array_filter([$halaman['id'], $halaman['bab_id'] ?? null, $halaman['buku_id'] ?? null]);
        $level  = [];
        foreach ($this->db->table('d_wiki_pantau')->whereIn('item_id', $urutan)->get()->getResultArray() as $p) {
            $jarak = array_search((int) $p['item_id'], array_map('intval', array_values($urutan)), true);
            if (! isset($level[$p['user_id']]) || $jarak < $level[$p['user_id']][0]) {
                $level[$p['user_id']] = [$jarak, $p['level']];
            }
        }
        $cukup   = ['baru' => ['baru', 'pembaruan', 'komentar'], 'pembaruan' => ['pembaruan', 'komentar'], 'komentar' => ['komentar']][$jenis];
        $tujuan  = array_keys(array_filter($level, static fn ($l) => in_array($l[1], $cukup, true)));
        // pemilik halaman & penulis komentar yang dibalas ikut diberi tahu, kecuali memilih Abaikan
        foreach (array_filter([$jenis !== 'baru' ? (int) $halaman['pemilik_id'] : null, $balasUntuk]) as $u) {
            if (($level[$u][1] ?? '') !== 'abaikan') {
                $tujuan[] = $u;
            }
        }
        $pesan = ['baru' => 'membuat halaman', 'pembaruan' => 'mengubah halaman', 'komentar' => 'berkomentar di'][$jenis];
        foreach (array_unique($tujuan) as $u) {
            if ((int) $u !== $this->userId) {
                $this->db->table('d_wiki_notifikasi')->insert([
                    'user_id' => $u, 'item_id' => $halaman['id'], 'pelaku_id' => $this->userId ?: null, 'pesan' => $pesan, 'created_at' => $this->now(),
                ]);
            }
        }
    }

    public function jumlahNotifikasi(): int
    {
        return $this->db->table('d_wiki_notifikasi')->where(['user_id' => $this->userId, 'dibaca' => 0])->countAllResults();
    }

    // ------------------------------------------------------------------ Hapus & sampah

    /** Ke sampah. Isi buku/bab ikut terhapus bersama induknya. */
    public function keSampah(array $item): void
    {
        $q = $this->db->table('d_wiki')->where('deleted_at', null)->groupStart()->where('id', $item['id']);
        if ($item['tipe'] === 'buku') {
            $q->orWhere('buku_id', $item['id']);
        } elseif ($item['tipe'] === 'bab') {
            $q->orWhere('bab_id', $item['id']);
        }
        $q->groupEnd()->update(['deleted_at' => $this->now(), 'deleted_by' => $this->userId ?: null, 'hapus_id' => $item['id']]);
    }

    /** @return string|null pesan kesalahan */
    public function pulihkan(array $item): ?string
    {
        foreach (['buku_id' => 'Buku', 'bab_id' => 'Bab'] as $k => $nama) {
            if ($item[$k] && ! $this->ambil((int) $item[$k])) {
                return $nama . ' induknya masih di sampah / sudah dihapus. Pulihkan ' . strtolower($nama) . ' induknya dulu.';
            }
        }
        $this->db->table('d_wiki')->where('hapus_id', $item['id'])->update(['deleted_at' => null, 'deleted_by' => null, 'hapus_id' => null]);

        return null;
    }

    public function hapusPermanen(array $item): int
    {
        // isi buku yang lebih dulu dihapus sendiri-sendiri juga ikut, supaya tidak jadi yatim
        $q = $this->db->table('d_wiki')->select('id')->where('hapus_id', $item['id']);
        if ($item['tipe'] === 'buku') {
            $q->orWhere('buku_id', $item['id']);
        } elseif ($item['tipe'] === 'bab') {
            $q->orWhere('bab_id', $item['id']);
        }
        $ids = array_map('intval', array_column($q->get()->getResultArray(), 'id'));
        if (! $ids) {
            return 0;
        }

        foreach ($this->db->table('d_wiki_lampiran')->whereIn('halaman_id', $ids)->get()->getResultArray() as $l) {
            $this->hapusLampiran($l);
        }
        // gambar yang masih dipakai halaman lain tetap disimpan
        $gambar = $this->db->table('d_wiki_gambar')->whereIn('halaman_id', $ids)->get()->getResultArray();
        $this->db->transStart();
        $this->db->table('d_wiki_referensi')->whereIn('dari_id', $ids)->delete();
        foreach (['d_wiki_tag', 'd_wiki_favorit', 'd_wiki_pantau', 'd_wiki_notifikasi', 'd_wiki_dilihat', 'd_wiki_izin'] as $t) {
            $this->db->table($t)->whereIn('item_id', $ids)->delete();
        }
        foreach (['d_wiki_revisi', 'd_wiki_komentar', 'd_wiki_draft'] as $t) {
            $this->db->table($t)->whereIn('halaman_id', $ids)->delete();
        }
        $this->db->table('d_wiki_rak_buku')->whereIn('rak_id', $ids)->orWhereIn('buku_id', $ids)->delete();
        $this->db->table('d_wiki')->whereIn('id', $ids)->delete();
        $this->db->transComplete();

        foreach ($gambar as $g) {
            $lain = $this->db->table('d_wiki_referensi')->where(['ke_jenis' => 'gambar', 'ke_id' => $g['id']])->get()->getRowArray();
            if ($lain) {
                $this->db->table('d_wiki_gambar')->where('id', $g['id'])->update(['halaman_id' => $lain['dari_id']]);
            } else {
                $this->hapusGambar($g);
            }
        }

        return count($ids);
    }

    // ------------------------------------------------------------------ Salin & pindah

    /** Salin item beserta isinya (hanya isi yang boleh dilihat). $tujuan: buku_id / bab_id baru */
    public function salin(array $item, string $judul, array $tujuan = []): int
    {
        $asal = $this->ambil((int) $item['id'], true);
        $baru = ['tipe' => $asal['tipe'], 'judul' => $judul, 'deskripsi' => $asal['deskripsi'], 'sampul_id' => $asal['sampul_id'], 'template_id' => $asal['template_id']];
        if (in_array($asal['tipe'], ['bab', 'halaman'], true)) {
            $baru['buku_id'] = $tujuan['buku_id'] ?? $asal['buku_id'];
            $baru['bab_id']  = $asal['tipe'] === 'halaman' ? ($tujuan['bab_id'] ?? null) : null;
            if (isset($tujuan['urutan'])) {
                $baru['urutan'] = $tujuan['urutan'];
            }
        }
        if ($asal['tipe'] === 'halaman') {
            $baru['template'] = $asal['template'];
        }
        $id = $this->buat($baru);
        $this->simpanTag($id, $this->tag((int) $asal['id']));

        if ($asal['tipe'] === 'halaman') {
            $this->simpanIsi($id, $judul, (string) $asal['html'], $asal['markdown'], $asal['editor'], 'Salinan dari "' . $asal['judul'] . '"');
            foreach ($this->lampiran((int) $asal['id']) as $l) {
                $file = null;
                if ($l['file']) {
                    $file = bin2hex(random_bytes(16)) . '.bin';
                    if (! @copy(self::folder('lampiran') . basename($l['file']), self::folder('lampiran') . $file)) {
                        continue;
                    }
                }
                $this->tambahLampiran($id, $l['nama'], $file, $l['link'], (int) $l['ukuran']);
            }
        } elseif ($asal['tipe'] === 'rak') {
            $this->aturRakBuku($id, array_column($this->bukuDiRak((int) $asal['id']), 'id'));
        } else {
            $isi = $asal['tipe'] === 'buku' ? $this->isiBuku((int) $asal['id']) : $this->halamanBab((int) $asal['id']);
            foreach ($isi as $i) {
                $this->salin($i, $i['judul'], [
                    'buku_id' => $asal['tipe'] === 'buku' ? $id : $baru['buku_id'],
                    'bab_id'  => $asal['tipe'] === 'bab' ? $id : null,
                    'urutan'  => $i['urutan'],
                ]);
            }
        }

        return $id;
    }

    public function halamanBab(int $babId, bool $cuplikan = false): array
    {
        return $this->saring($this->db->table('d_wiki')->select(self::KOLOM . ($cuplikan ? ', SUBSTR(teks, 1, 220) AS cuplikan' : ''), false)
            ->where('tipe', 'halaman')->where('bab_id', $babId)->where('deleted_at', null)
            ->orderBy('urutan')->orderBy('id')->get()->getResultArray());
    }

    /** Pindah halaman/bab ke buku (atau bab) lain */
    public function pindah(array $item, int $bukuId, ?int $babId): void
    {
        $urutan = 1 + (int) ($this->db->table('d_wiki')->selectMax('urutan')->where('buku_id', $bukuId)->get()->getRowArray()['urutan'] ?? 0);
        $this->db->transStart();
        $this->ubah((int) $item['id'], ['buku_id' => $bukuId, 'bab_id' => $item['tipe'] === 'halaman' ? $babId : null, 'urutan' => $urutan]);
        if ($item['tipe'] === 'bab') { // termasuk halaman yang sedang di sampah
            $this->db->table('d_wiki')->where('bab_id', $item['id'])->update(['buku_id' => $bukuId]);
        }
        $this->db->transComplete();
    }

    // ------------------------------------------------------------------ Pencarian

    /**
     * Bahasa pencarian: kata biasa, "frasa persis", [tag] / [tag=nilai], {type:page|buku}, {in_name:x}, {created_by:me}, ...
     * Sama seperti BookStack; form pencarian lanjutan mengirim parameter terpisah.
     */
    public function cari(array $f): array
    {
        $kata  = trim((string) ($f['q'] ?? ''));
        $frasa = $tag = [];
        $kata  = preg_replace_callback('/"([^"]+)"/', static function ($m) use (&$frasa) {
            $frasa[] = $m[1];

            return ' ';
        }, $kata);
        $kata = preg_replace_callback('/\[([^\]=]+)(?:=([^\]]*))?\]/', static function ($m) use (&$tag) {
            $tag[] = [trim($m[1]), isset($m[2]) ? trim($m[2]) : null];

            return ' ';
        }, $kata);
        if (! empty($f['frasa'])) {
            $frasa[] = trim($f['frasa']);
        }
        if (! empty($f['tag'])) {
            [$n, $v] = array_pad(explode('=', $f['tag'], 2), 2, null);
            $tag[]   = [trim($n), $v === null ? null : trim($v)];
        }
        $token = array_slice(array_values(array_unique(preg_split('/\s+/u', trim($kata), -1, PREG_SPLIT_NO_EMPTY))), 0, 12);
        $tipe  = array_values(array_intersect((array) ($f['tipe'] ?? []), array_keys(self::TIPE)));

        $q = $this->db->table('d_wiki w')->select('w.' . str_replace(', ', ', w.', self::KOLOM) . ', w.teks', false)->where('w.deleted_at', null);
        if ($tipe) {
            $q->whereIn('w.tipe', $tipe);
        }
        foreach (array_merge($token, $frasa) as $k) {
            $q->groupStart()->like('w.judul', $k)->orLike('w.deskripsi', $k)->orLike('w.teks', $k)
                ->orWhere('EXISTS (SELECT 1 FROM d_wiki_tag t WHERE t.item_id = w.id AND (t.nama LIKE ' . $this->db->escape('%' . $this->db->escapeLikeString($k) . '%') . " ESCAPE '!' OR t.nilai LIKE " . $this->db->escape('%' . $this->db->escapeLikeString($k) . '%') . " ESCAPE '!'))", null, false)
                ->groupEnd();
        }
        foreach ($tag as [$n, $v]) {
            $q->where('EXISTS (SELECT 1 FROM d_wiki_tag t WHERE t.item_id = w.id AND t.nama = ' . $this->db->escape($n) . ($v !== null && $v !== '' ? ' AND t.nilai = ' . $this->db->escape($v) : '') . ')', null, false);
        }
        foreach (['dibuat_saya' => 'created_by', 'diubah_saya' => 'updated_by', 'milik_saya' => 'pemilik_id'] as $k => $kol) {
            if (! empty($f[$k])) {
                $q->where('w.' . $kol, $this->userId);
            }
        }
        $lihat = 'EXISTS (SELECT 1 FROM d_wiki_dilihat d WHERE d.item_id = w.id AND d.user_id = ' . $this->userId . ')';
        if (! empty($f['sudah_dilihat'])) {
            $q->where($lihat, null, false);
        }
        if (! empty($f['belum_dilihat'])) {
            $q->where('NOT ' . $lihat, null, false);
        }
        if (! empty($f['ada_izin'])) {
            $q->where('EXISTS (SELECT 1 FROM d_wiki_izin z WHERE z.item_id = w.id)', null, false);
        }
        foreach (['ubah_dari' => 'w.updated_at >=', 'ubah_sampai' => 'w.updated_at <=', 'buat_dari' => 'w.created_at >=', 'buat_sampai' => 'w.created_at <='] as $k => $kol) {
            if (! empty($f[$k]) && preg_match('/^\d{4}-\d\d-\d\d$/', $f[$k])) {
                $q->where($kol, $f[$k] . (str_contains($kol, '<') ? ' 23:59:59' : ' 00:00:00'));
            }
        }
        if (! empty($f['di']) && ($di = $this->ambil((int) $f['di']))) {
            $q->where($di['tipe'] === 'bab' ? 'w.bab_id' : 'w.buku_id', $di['id']);
        }

        $hasil = $this->saring($q->orderBy('w.updated_at', 'DESC')->limit(1000)->get()->getResultArray());
        $cari  = array_merge($token, $frasa);
        foreach ($hasil as &$h) {
            $judul = mb_strtolower($h['judul']);
            $teks  = mb_strtolower((string) $h['teks']);
            $skor  = 0;
            foreach ($cari as $k) {
                $k     = mb_strtolower($k);
                $skor += (str_contains($judul, $k) ? 40 : 0) + ($judul === $k ? 60 : 0) + min(20, substr_count($teks, $k));
            }
            $h['skor']     = $skor;
            $h['cuplikan'] = self::cuplikan($h['tipe'] === 'halaman' ? (string) $h['teks'] : (string) $h['deskripsi'], $cari);
            unset($h['teks']);
        }
        unset($h);
        usort($hasil, static fn ($a, $b) => $b['skor'] <=> $a['skor']);

        return ['hasil' => $hasil, 'kata' => $cari];
    }

    private static function cuplikan(string $teks, array $kata): string
    {
        $teks = preg_replace('/\s+/u', ' ', $teks) ?? '';
        $pos  = false;
        foreach ($kata as $k) {
            if (($pos = mb_stripos($teks, $k)) !== false) {
                break;
            }
        }
        $mulai = $pos === false ? 0 : max(0, $pos - 80);

        return ($mulai > 0 ? '…' : '') . mb_substr($teks, $mulai, 260) . (mb_strlen($teks) > $mulai + 260 ? '…' : '');
    }
}
