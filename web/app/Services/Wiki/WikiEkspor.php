<?php

namespace App\Services\Wiki;

use Dompdf\Dompdf;
use Dompdf\Options;
use ZipArchive;

/**
 * Ekspor buku / bab / halaman Wiki NOC ke HTML, PDF, teks, Markdown, dan ZIP.
 * Isi ZIP memakai susunan "portable ZIP" BookStack (data.json + files/), jadi bisa diimpor lagi
 * di portal ini lewat menu Impor.
 */
class WikiEkspor
{
    private array $file = []; // nama di zip => path asli

    public function __construct(private WikiData $wiki)
    {
    }

    /** @return array{tipe:string,judul:string,deskripsi:?string,bagian:list<array>} */
    private function susun(array $item): array
    {
        $lengkap = fn (array $h) => $this->wiki->ambil((int) $h['id'], true);
        $bagian  = [];
        if ($item['tipe'] === 'halaman') {
            $bagian[] = $lengkap($item);
        } elseif ($item['tipe'] === 'bab') {
            $bagian = array_map($lengkap, $this->wiki->halamanBab((int) $item['id']));
        } else {
            foreach ($this->wiki->isiBuku((int) $item['id']) as $i) {
                if ($i['tipe'] === 'bab') {
                    $i['halaman'] = array_map($lengkap, $i['halaman']);
                    $bagian[]     = $i;
                } else {
                    $bagian[] = $lengkap($i);
                }
            }
        }

        return ['tipe' => $item['tipe'], 'judul' => $item['judul'], 'deskripsi' => $item['deskripsi'], 'bagian' => $bagian];
    }

    /** Gambar ditanam (base64) supaya file ekspor berdiri sendiri */
    private function tanam(string $html): string
    {
        $html = preg_replace_callback('~src="wiki://gambar/(\d+)"~', function ($m) {
            $g    = $this->wiki->gambar((int) $m[1]);
            $path = $g ? WikiData::folder('gambar') . basename($g['file']) : '';
            if (! $g || ! is_file($path) || ! $this->wiki->bolehGambar($g)) {
                return 'src=""';
            }

            return 'src="data:' . $g['mime'] . ';base64,' . base64_encode(file_get_contents($path)) . '"';
        }, $html);

        return WikiHtml::tampil($html);
    }

    public function html(array $item, bool $pdf = false): string
    {
        return wk_view('ekspor', ['d' => $this->susun($item), 'pdf' => $pdf, 'tanam' => fn ($h) => $this->tanam((string) $h)]);
    }

    public function pdf(array $item): string
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        $o = new Options();
        $o->set('isRemoteEnabled', false);
        $o->set('isPhpEnabled', false);
        $o->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($o);
        $pdf->loadHtml($this->html($item, true), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $pdf->getCanvas()->page_text(500, 815, '{PAGE_NUM} / {PAGE_COUNT}', null, 8, [.5, .5, .5]);

        return $pdf->output();
    }

    public function teks(array $item): string
    {
        return $this->tulis($item, static fn ($h) => WikiHtml::teks((string) $h['html']), static fn ($t, $l) => $t . "\n" . str_repeat($l === 1 ? '=' : '-', mb_strlen($t)));
    }

    public function markdown(array $item): string
    {
        return WikiHtml::tampilMarkdown($this->tulis(
            $item,
            static fn ($h) => $h['editor'] === 'markdown' && $h['markdown'] ? $h['markdown'] : WikiHtml::keMarkdown((string) $h['html']),
            static fn ($t, $l) => str_repeat('#', $l) . ' ' . $t
        ));
    }

    private function tulis(array $item, callable $isi, callable $judul): string
    {
        $d   = $this->susun($item);
        $out = $judul($d['judul'], 1) . "\n\n" . ($d['deskripsi'] ? $d['deskripsi'] . "\n\n" : '');
        if ($d['tipe'] === 'halaman') {
            return $out . $isi($d['bagian'][0]) . "\n";
        }
        foreach ($d['bagian'] as $b) {
            $out .= $judul($b['judul'], 2) . "\n\n";
            if ($b['tipe'] === 'bab') {
                $out .= $b['deskripsi'] ? $b['deskripsi'] . "\n\n" : '';
                foreach ($b['halaman'] as $h) {
                    $out .= $judul($h['judul'], 3) . "\n\n" . $isi($h) . "\n\n";
                }
            } else {
                $out .= $isi($b) . "\n\n";
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ ZIP

    /** @return string path file zip sementara (hapus setelah dikirim) */
    public function zip(array $item): string
    {
        $this->file = [];
        $d    = $this->susun($item);
        $data = ['exported_at' => date('c'), 'instance' => ['id' => 'management-noc', 'version' => 'wiki-noc-1']];
        if ($item['tipe'] === 'halaman') {
            $data['page'] = $this->zipHalaman($d['bagian'][0]);
        } elseif ($item['tipe'] === 'bab') {
            $data['chapter'] = $this->zipBab($item + ['halaman' => $d['bagian']]);
        } else {
            $buku = ['id' => (int) $item['id'], 'name' => $item['judul'], 'description_html' => $this->deskripsi($item), 'tags' => $this->zipTag((int) $item['id']), 'chapters' => [], 'pages' => []];
            if ($item['sampul_id'] && ($g = $this->wiki->gambar((int) $item['sampul_id']))) {
                $buku['cover'] = $this->tambahFile('gambar', $g['file']);
            }
            foreach ($d['bagian'] as $b) {
                if ($b['tipe'] === 'bab') {
                    $buku['chapters'][] = $this->zipBab($b);
                } else {
                    $buku['pages'][] = $this->zipHalaman($b);
                }
            }
            $data['book'] = $buku;
        }

        $path = tempnam(sys_get_temp_dir(), 'wiki');
        $zip  = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('File ZIP tidak bisa dibuat.');
        }
        $zip->addFromString('data.json', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        foreach ($this->file as $nama => $asal) {
            if (is_file($asal)) {
                $zip->addFile($asal, 'files/' . $nama);
            }
        }
        $zip->close();

        return $path;
    }

    private function tambahFile(string $folder, string $file): string
    {
        $file = basename($file);
        $this->file[$file] = WikiData::folder($folder) . $file;

        return $file;
    }

    private function deskripsi(array $i): string
    {
        return $i['deskripsi'] ? '<p>' . nl2br(e($i['deskripsi'])) . '</p>' : '';
    }

    private function zipTag(int $id): array
    {
        return array_map(static fn ($t) => ['name' => $t['nama'], 'value' => $t['nilai']], $this->wiki->tag($id));
    }

    private function zipBab(array $b): array
    {
        return [
            'id' => (int) $b['id'], 'name' => $b['judul'], 'description_html' => $this->deskripsi($b), 'priority' => (int) $b['urutan'],
            'tags' => $this->zipTag((int) $b['id']), 'pages' => array_map(fn ($h) => $this->zipHalaman($h), $b['halaman']),
        ];
    }

    private function zipHalaman(array $h): array
    {
        $gambar = $lampiran = [];
        foreach (WikiHtml::referensi((string) $h['html'])['gambar'] as $id) {
            $g = $this->wiki->gambar($id);
            if ($g && $this->wiki->bolehGambar($g)) {
                $gambar[] = ['id' => $id, 'name' => $g['nama'], 'file' => $this->tambahFile('gambar', $g['file']), 'type' => $g['jenis'] === 'drawio' ? 'drawio' : 'gallery'];
            }
        }
        foreach ($this->wiki->lampiran((int) $h['id']) as $l) {
            $lampiran[] = ['id' => (int) $l['id'], 'name' => $l['nama']] + ($l['file'] ? ['file' => $this->tambahFile('lampiran', $l['file'])] : ['link' => $l['link']]);
        }
        $ref = static fn (?string $s) => preg_replace_callback('~wiki://(rak|buku|bab|halaman|gambar|lampiran)/(\d+)~', static fn ($m) => $m[1] === 'rak' ? url('wiki/rak/' . $m[2])
            : '[[bsexport:' . ['buku' => 'book', 'bab' => 'chapter', 'halaman' => 'page', 'gambar' => 'image', 'lampiran' => 'attachment'][$m[1]] . ':' . $m[2] . ']]', (string) $s);

        $out = [
            'id' => (int) $h['id'], 'name' => $h['judul'], 'html' => $ref($h['html']), 'priority' => (int) $h['urutan'],
            'attachments' => $lampiran, 'images' => $gambar, 'tags' => $this->zipTag((int) $h['id']),
        ];
        if ($h['editor'] === 'markdown') {
            $out['markdown'] = $ref($h['markdown']);
        }

        return $out;
    }
}
