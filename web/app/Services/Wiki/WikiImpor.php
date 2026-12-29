<?php

namespace App\Services\Wiki;

use ZipArchive;

/**
 * Impor ZIP ke Wiki NOC: hasil ekspor "Portable ZIP" BookStack (buku / bab / halaman)
 * maupun hasil ekspor ZIP portal ini. Dipakai halaman Impor dan perintah `php artisan wiki:impor`.
 */
class WikiImpor
{
    private const MAKS_FILE  = 100 * 1024 * 1024;  // per file di dalam zip
    private const MAKS_TOTAL = 1024 * 1024 * 1024; // seluruh file

    private ZipArchive $zip;
    private array $peta = ['page' => [], 'chapter' => [], 'book' => [], 'image' => [], 'attachment' => []];
    private array $halaman = [];
    public array $peringatan = [];
    public int $jumlah = 0;

    public function __construct(private WikiData $wiki)
    {
    }

    /** Baca data.json: ['tipe' => buku|bab|halaman, 'judul' => ..., 'data' => [...], 'rincian' => 'n bab, n halaman'] */
    public function baca(string $path): array
    {
        $this->zip = new ZipArchive();
        if ($this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('File bukan ZIP yang valid.');
        }
        $total = 0;
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $total += $this->zip->statIndex($i)['size'] ?? 0;
        }
        if ($total > self::MAKS_TOTAL) {
            throw new \RuntimeException('Isi ZIP terlalu besar.');
        }
        $json = $this->zip->getFromName('data.json');
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data)) {
            throw new \RuntimeException('ZIP ini tidak berisi data.json. Pakai file dari menu Export > Portable ZIP di BookStack, atau ekspor ZIP dari Wiki NOC.');
        }
        foreach (['book' => 'buku', 'chapter' => 'bab', 'page' => 'halaman'] as $k => $tipe) {
            if (! empty($data[$k]['name'])) {
                $bab = count($data[$k]['chapters'] ?? []);
                $hal = $k === 'page' ? 1 : count($data[$k]['pages'] ?? []) + array_sum(array_map(static fn ($c) => count($c['pages'] ?? []), $data[$k]['chapters'] ?? []));

                return ['tipe' => $tipe, 'judul' => (string) $data[$k]['name'], 'data' => $data[$k], 'rincian' => ($bab ? $bab . ' bab, ' : '') . $hal . ' halaman'];
            }
        }
        throw new \RuntimeException('ZIP tidak berisi buku, bab, atau halaman.');
    }

    /** @param int|null $bukuId wajib untuk ZIP bab & halaman */
    public function jalankan(string $path, ?int $bukuId = null, ?int $babId = null): array
    {
        @set_time_limit(600);
        @ini_set('memory_limit', '1024M');
        $isi = $this->baca($path);
        $d   = $isi['data'];
        if ($isi['tipe'] !== 'buku' && ! $bukuId) {
            throw new \RuntimeException('Pilih buku tujuan untuk ZIP yang berisi ' . $isi['tipe'] . '.');
        }

        if ($isi['tipe'] === 'buku') {
            $id = $this->wiki->buat(['tipe' => 'buku', 'judul' => $this->judul($d), 'deskripsi' => $this->deskripsi($d)]);
            $this->peta['book'][(int) ($d['id'] ?? 0)] = $id;
            $this->tag($id, $d);
            if (! empty($d['cover']) && ($g = $this->gambar((string) $d['cover'], 'sampul', 'sampul', null))) {
                $this->wiki->ubah($id, ['sampul_id' => $g], false);
            }
            foreach ($d['chapters'] ?? [] as $c) {
                $this->bab($c, $id);
            }
            foreach ($d['pages'] ?? [] as $p) {
                $this->halaman($p, $id, null);
            }
        } elseif ($isi['tipe'] === 'bab') {
            $id = $this->bab($d, $bukuId, true);
        } else {
            $id = $this->halaman($d, $bukuId, $babId, true);
        }

        // tahap 2: setelah semua id diketahui, tautan antar halaman & gambar disambungkan
        foreach ($this->halaman as [$hid, $p]) {
            $html = $this->sambung((string) ($p['html'] ?? ''));
            $md   = isset($p['markdown']) && $p['markdown'] !== '' ? $this->sambung((string) $p['markdown']) : null;
            // <div drawio-diagram="id lama"> ikut memakai id gambar yang baru
            $html = preg_replace_callback('~drawio-diagram="(\d+)"~', fn ($m) => isset($this->peta['image'][(int) $m[1]]) ? 'drawio-diagram="' . $this->peta['image'][(int) $m[1]] . '"' : '', $html);
            $this->wiki->simpanIsi($hid, $this->judul($p), $html, $md, $md ? 'markdown' : 'wysiwyg', 'Impor dari ZIP');
            $this->jumlah++;
        }
        $this->zip->close();

        $item = $this->wiki->ambil($id);
        $this->wiki->aktivitas('impor', $item);

        return $item;
    }

    private function judul(array $d): string
    {
        return mb_substr(trim((string) ($d['name'] ?? '')), 0, 255) ?: 'Tanpa judul';
    }

    private function deskripsi(array $d): ?string
    {
        return WikiHtml::teks(WikiHtml::bersihkan((string) ($d['description_html'] ?? ''))) ?: null;
    }

    private function tag(int $id, array $d): void
    {
        $this->wiki->simpanTag($id, array_map(static fn ($t) => ['nama' => $t['name'] ?? '', 'nilai' => $t['value'] ?? ''], array_filter($d['tags'] ?? [], 'is_array')));
    }

    private function bab(array $c, int $bukuId, bool $diAkhir = false): int
    {
        $data = ['tipe' => 'bab', 'buku_id' => $bukuId, 'judul' => $this->judul($c), 'deskripsi' => $this->deskripsi($c)];
        if (! $diAkhir) {
            $data['urutan'] = (int) ($c['priority'] ?? 0);
        }
        $id = $this->wiki->buat($data);
        $this->peta['chapter'][(int) ($c['id'] ?? 0)] = $id;
        $this->tag($id, $c);
        foreach ($c['pages'] ?? [] as $p) {
            $this->halaman($p, $bukuId, $id);
        }

        return $id;
    }

    private function halaman(array $p, int $bukuId, ?int $babId, bool $diAkhir = false): int
    {
        $data = ['tipe' => 'halaman', 'buku_id' => $bukuId, 'bab_id' => $babId, 'judul' => $this->judul($p)];
        if (! $diAkhir) {
            $data['urutan'] = (int) ($p['priority'] ?? 0);
        }
        $id = $this->wiki->buat($data);
        $this->peta['page'][(int) ($p['id'] ?? 0)] = $id;
        $this->tag($id, $p);

        foreach ($p['images'] ?? [] as $g) {
            $baru = $this->gambar((string) ($g['file'] ?? ''), (string) ($g['name'] ?? 'gambar'), ($g['type'] ?? '') === 'drawio' ? 'drawio' : 'gambar', $id);
            if ($baru) {
                $this->peta['image'][(int) ($g['id'] ?? 0)] = $baru;
            } else {
                $this->peringatan[] = 'Gambar "' . ($g['name'] ?? '?') . '" di halaman "' . $data['judul'] . '" tidak bisa diimpor (hanya PNG, JPG, GIF, WebP).';
            }
        }
        foreach ($p['attachments'] ?? [] as $l) {
            $nama = (string) ($l['name'] ?? 'lampiran');
            if (! empty($l['link'])) {
                $link = WikiHtml::amanUrl((string) $l['link']);
                if ($link) {
                    $this->peta['attachment'][(int) ($l['id'] ?? 0)] = $this->wiki->tambahLampiran($id, $nama, null, $link);
                }
                continue;
            }
            $biner = $this->berkas((string) ($l['file'] ?? ''));
            if ($biner === null) {
                $this->peringatan[] = 'Lampiran "' . $nama . '" di halaman "' . $data['judul'] . '" tidak ada di ZIP.';
                continue;
            }
            $file = bin2hex(random_bytes(16)) . '.bin';
            file_put_contents(WikiData::folder('lampiran') . $file, $biner);
            $this->peta['attachment'][(int) ($l['id'] ?? 0)] = $this->wiki->tambahLampiran($id, $nama, $file, null, strlen($biner));
        }
        $this->halaman[] = [$id, $p];

        return $id;
    }

    private function berkas(string $nama): ?string
    {
        if ($nama === '' || $nama !== basename($nama)) {
            return null;
        }
        $st = $this->zip->statName('files/' . $nama);
        if (! $st || $st['size'] > self::MAKS_FILE) {
            return null;
        }
        $isi = $this->zip->getFromName('files/' . $nama);

        return $isi === false ? null : $isi;
    }

    private function gambar(string $file, string $nama, string $jenis, ?int $halamanId): ?int
    {
        $biner = $this->berkas($file);

        return $biner === null ? null : $this->wiki->simpanGambar($biner, '', $nama, $jenis, $halamanId);
    }

    private function sambung(string $s): string
    {
        $tipe = ['page' => 'halaman', 'chapter' => 'bab', 'book' => 'buku', 'image' => 'gambar', 'attachment' => 'lampiran'];

        return preg_replace_callback('~\[\[bsexport:(page|chapter|book|image|attachment):(\d+)\]\]~', function ($m) use ($tipe) {
            $id = $this->peta[$m[1]][(int) $m[2]] ?? null;

            return $id ? 'wiki://' . $tipe[$m[1]] . '/' . $id : '#';
        }, $s) ?? $s;
    }
}
