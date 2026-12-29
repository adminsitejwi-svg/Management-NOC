<?php

namespace App\Services\Wiki;

use DOMDocument;
use DOMElement;
use DOMNode;
use Masterminds\HTML5;

/**
 * Pengolah isi halaman Wiki NOC: pembersih HTML (anti script), tautan internal, daftar isi,
 * teks polos untuk pencarian, HTML -> Markdown, dan perbandingan revisi.
 *
 * Tautan internal disimpan sebagai wiki://halaman/12 atau wiki://gambar/5 supaya isi tetap benar
 * di alamat mana pun (localhost, ngrok, hosting). Diubah ke URL asli saat ditampilkan.
 */
class WikiHtml
{
    private const TAG = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'a', 'img', 'strong', 'b', 'em', 'i', 'u', 's',
        'strike', 'del', 'ins', 'sub', 'sup', 'mark', 'small', 'code', 'pre', 'kbd', 'samp', 'var', 'blockquote', 'ul', 'ol',
        'li', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col', 'figure',
        'figcaption', 'details', 'summary', 'input',
    ];

    /** Isi elemen ini ikut dibuang (elemen lain yang tidak dikenal hanya dibuka bungkusnya). */
    private const BUANG = [
        'script', 'style', 'object', 'embed', 'applet', 'noscript', 'template', 'svg', 'math', 'link', 'meta', 'base', 'title',
        'textarea', 'select', 'button', 'frame', 'frameset',
    ];

    private const ATRIBUT = [
        'id', 'class', 'title', 'alt', 'width', 'height', 'colspan', 'rowspan', 'scope', 'href', 'target', 'src', 'start', 'dir',
        'lang', 'open', 'style', 'drawio-diagram', 'type', 'checked',
    ];

    private const GAYA = '~^(color|background-color|text-align|vertical-align|width|height|max-width|min-width|font-size|font-weight|font-style|font-family|'
        . 'text-decoration|line-height|white-space|list-style-type|float|(padding|margin)(-(left|right|top|bottom))?|'
        . 'border(-(left|right|top|bottom))?(-(width|style|color))?|border-collapse|border-spacing|border-radius)$~';

    private const KELAS = '~^(callout|info|success|warning|danger|align-(left|right|center)|language-[\w+#.-]{1,30}|page-break|task-list-item|contains-task-list)$~';

    /**
     * @param callable|null $simpanGambar fn(string $biner, string $mime): ?int — menyimpan gambar tempelan (data:image/...)
     */
    public static function bersihkan(string $html, ?callable $simpanGambar = null): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $wadah = self::urai($html);
        self::saring($wadah, $simpanGambar);
        self::beriIdJudul($wadah);

        return trim(self::isiHtml($wadah));
    }

    private static function urai(string $html): DOMElement
    {
        $h5  = new HTML5(['disable_html_ns' => true]);
        $dom = new DOMDocument('1.0', 'UTF-8');
        // karakter kontrol tidak sah di DOM/XML
        $html = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $html) ?? '';
        $frag  = $h5->loadHTMLFragment($html, ['target_document' => $dom]);
        $wadah = $dom->createElement('div');
        $wadah->appendChild($frag);
        $dom->appendChild($wadah);

        return $wadah;
    }

    private static function isiHtml(DOMNode $n): string
    {
        $h5  = new HTML5(['disable_html_ns' => true]);
        $out = '';
        foreach ($n->childNodes as $c) {
            $out .= $h5->saveHTML($c);
        }

        return $out;
    }

    private static function saring(DOMNode $induk, ?callable $simpanGambar): void
    {
        foreach (iterator_to_array($induk->childNodes) as $n) {
            if ($n->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if ($n->nodeType === XML_CDATA_SECTION_NODE) {
                $induk->replaceChild($n->ownerDocument->createTextNode($n->nodeValue), $n);
                continue;
            }
            if (! $n instanceof DOMElement) {
                $induk->removeChild($n);
                continue;
            }

            $tag = strtolower($n->tagName);

            // video/embed: diganti tautan biasa (iframe luar diblokir CSP)
            if (in_array($tag, ['iframe', 'video', 'audio'], true)) {
                $src = $n->getAttribute('src');
                if ($src === '' && ($s = $n->getElementsByTagName('source')->item(0))) {
                    $src = $s->getAttribute('src');
                }
                if (preg_match('~^(https?:)?//~i', $src)) {
                    $a = $n->ownerDocument->createElement('a');
                    $a->setAttribute('href', $src);
                    $a->setAttribute('target', '_blank');
                    $a->setAttribute('rel', 'noopener noreferrer');
                    $a->appendChild($n->ownerDocument->createTextNode($src));
                    $induk->replaceChild($a, $n);
                } else {
                    $induk->removeChild($n);
                }
                continue;
            }

            if (in_array($tag, self::BUANG, true)) {
                $induk->removeChild($n);
                continue;
            }

            self::saring($n, $simpanGambar);

            if (! in_array($tag, self::TAG, true) || ($tag === 'input' && strtolower($n->getAttribute('type')) !== 'checkbox')) {
                while ($n->firstChild) {
                    $induk->insertBefore($n->firstChild, $n);
                }
                $induk->removeChild($n);
                continue;
            }

            self::saringAtribut($n, $tag, $simpanGambar);
            if ($tag === 'img' && $n->getAttribute('src') === '') {
                $induk->removeChild($n);
            }
        }
    }

    private static function saringAtribut(DOMElement $n, string $tag, ?callable $simpanGambar): void
    {
        foreach (iterator_to_array($n->attributes) as $at) {
            $nama  = strtolower($at->nodeName);
            $nilai = trim((string) $at->nodeValue);

            if (! in_array($nama, self::ATRIBUT, true)) {
                $n->removeAttributeNode($at);
                continue;
            }

            $baru = match ($nama) {
                'href'           => $tag === 'a' ? self::amanUrl($nilai) : null,
                'src'            => $tag === 'img' ? self::amanSrc($nilai, $simpanGambar) : null,
                'style'          => self::amanGaya($nilai),
                'class'          => implode(' ', array_filter(preg_split('/\s+/', $nilai), static fn ($k) => preg_match(self::KELAS, $k))),
                'id'             => self::amanId($nilai),
                'target'         => $nilai === '_blank' ? '_blank' : null,
                'type'           => $tag === 'input' ? 'checkbox' : ($tag === 'ol' && preg_match('/^[1aAiI]$/', $nilai) ? $nilai : null),
                'drawio-diagram' => ctype_digit($nilai) ? $nilai : null,
                'open'           => $tag === 'details' ? 'open' : null,
                'checked'        => $tag === 'input' ? 'checked' : null,
                default          => $nilai,
            };

            if ($baru === null || $baru === '') {
                if (! ($nama === 'alt' && $baru === '')) {
                    $n->removeAttribute($at->nodeName);
                }
            } else {
                $n->setAttribute($nama, $baru);
            }
        }

        if ($tag === 'a' && $n->getAttribute('target') === '_blank') {
            $n->setAttribute('rel', 'noopener noreferrer');
        }
        if ($tag === 'input') {
            $n->setAttribute('type', 'checkbox');
            $n->setAttribute('disabled', 'disabled');
        }
    }

    private static function amanId(string $id): ?string
    {
        $id = preg_replace('/[^\w-]+/u', '-', $id);
        if ($id === '' || $id === '-') {
            return null;
        }

        // awalan khusus agar tidak bentrok dengan id elemen halaman portal
        return str_starts_with($id, 'bkmrk-') ? $id : 'bkmrk-' . $id;
    }

    public static function amanUrl(string $url): ?string
    {
        $url   = trim(preg_replace('/[\x00-\x20\x7F]+/', ' ', $url));
        $rapat = preg_replace('/\s+/', '', $url);
        if ($rapat === '') {
            return null;
        }
        if ($rapat[0] === '#') {
            $id = self::amanId(rawurldecode(substr($rapat, 1)));

            return $id === null ? null : '#' . $id;
        }
        if ($token = self::keToken($url)) {
            return $token;
        }
        if (preg_match('~^([a-z][a-z0-9+.-]*):~i', $rapat, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel', 'ftp', 'ftps', 'ssh', 'telnet'], true) ? $url : null;
        }

        return str_replace(' ', '%20', $url);
    }

    private static function amanSrc(string $src, ?callable $simpanGambar): ?string
    {
        if (preg_match('~^data:(image/(?:png|jpe?g|gif|webp));base64,(.+)$~is', $src, $m)) {
            $biner = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
            $id    = $biner && $simpanGambar ? $simpanGambar($biner, strtolower($m[1])) : null;

            return $id ? 'wiki://gambar/' . $id : null;
        }
        if ($token = self::keToken($src)) {
            return str_starts_with($token, 'wiki://gambar/') ? $token : null;
        }

        return preg_match('~^https?://~i', $src) ? $src : null;
    }

    private static function amanGaya(string $style): string
    {
        $out = [];
        foreach (explode(';', $style) as $d) {
            [$p, $v] = array_pad(explode(':', $d, 2), 2, '');
            $p = strtolower(trim($p));
            $v = trim($v);
            if ($v !== '' && preg_match(self::GAYA, $p) && ! preg_match('~url|expression|[\\\\<>@{}]|/\*~i', $v)) {
                $out[] = $p . ': ' . $v;
            }
        }

        return implode('; ', $out);
    }

    /** URL portal (…/Wiki/halaman/12#x) -> wiki://halaman/12#x; URL lain -> null */
    private static function keToken(string $url): ?string
    {
        if (preg_match('~^wiki://(rak|buku|bab|halaman|gambar|lampiran)/(\d+)(#[\w%-]+)?$~i', $url, $m)) {
            return 'wiki://' . strtolower($m[1]) . '/' . $m[2] . ($m[3] ?? '');
        }
        $dasar = rtrim(url('/'), '/');
        $jalur = str_starts_with($url, $dasar . '/') ? substr($url, strlen($dasar)) : $url;
        if (preg_match('~^https?://~i', $jalur)) {
            return null; // situs lain
        }
        if (preg_match('~^[^?]*?(?:^|/)Wiki/(rak|buku|bab|halaman|gambar|lampiran)/(\d+)(#[\w%-]+)?$~i', $jalur, $m)) {
            return 'wiki://' . strtolower($m[1]) . '/' . $m[2] . ($m[3] ?? '');
        }

        return null;
    }

    private static function beriIdJudul(DOMElement $wadah): void
    {
        $dipakai = [];
        foreach ($wadah->getElementsByTagName('*') as $el) {
            if ($id = $el->getAttribute('id')) {
                if (isset($dipakai[$id])) {
                    $el->removeAttribute('id');
                }
                $dipakai[$id] = true;
            }
        }
        foreach ($wadah->getElementsByTagName('*') as $el) {
            if (! preg_match('/^h[1-6]$/', $el->tagName) || $el->getAttribute('id') !== '' || trim($el->textContent) === '') {
                continue;
            }
            $dasar = 'bkmrk-' . (trim(mb_substr(preg_replace('/[^a-z0-9]+/', '-', strtolower($el->textContent)), 0, 40), '-') ?: 'judul');
            $id    = $dasar;
            for ($i = 2; isset($dipakai[$id]); $i++) {
                $id = $dasar . '-' . $i;
            }
            $dipakai[$id] = true;
            $el->setAttribute('id', $id);
        }
    }

    /** wiki://halaman/12 -> URL asli untuk ditampilkan / dibuka di editor */
    public static function tampil(?string $html): string
    {
        return preg_replace_callback(
            '~(href|src)="wiki://(rak|buku|bab|halaman|gambar|lampiran)/(\d+)(#[\w%-]+)?"~',
            static fn ($m) => $m[1] . '="' . e(url('wiki/' . $m[2] . '/' . $m[3]) . ($m[4] ?? '')) . '"',
            (string) $html
        ) ?? '';
    }

    /** Markdown: token wiki:// <-> URL asli */
    public static function tampilMarkdown(?string $md): string
    {
        return preg_replace_callback('~wiki://(rak|buku|bab|halaman|gambar|lampiran)/(\d+)~', static fn ($m) => url('wiki/' . $m[1] . '/' . $m[2]), (string) $md) ?? '';
    }

    public static function simpanMarkdown(string $md): string
    {
        $dasar = preg_quote(rtrim(url('/'), '/'), '~');

        return preg_replace('~' . $dasar . '/(?:index\.php/)?Wiki/(rak|buku|bab|halaman|gambar|lampiran)/(\d+)~i', 'wiki://$1/$2', $md) ?? $md;
    }

    /** @return list<array{id:string,teks:string,level:int}> */
    public static function daftarIsi(string $html): array
    {
        $out = [];
        if (preg_match_all('~<h([1-6])[^>]*\bid="([^"]+)"[^>]*>(.*?)</h\1>~is', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $h) {
                $teks = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if ($teks !== '') {
                    $out[] = ['id' => $h[2], 'teks' => mb_strimwidth($teks, 0, 100, '…'), 'level' => (int) $h[1]];
                }
            }
        }
        $min = $out ? min(array_column($out, 'level')) : 1;
        foreach ($out as &$o) {
            $o['level'] -= $min;
        }

        return $out;
    }

    public static function teks(string $html): string
    {
        $html = preg_replace('~<br\s*/?>|</(p|div|h[1-6]|li|tr|pre|blockquote|summary|table|dt|dd|figcaption)>~i', "$0\n", $html);
        $html = preg_replace('~</t[dh]>~i', "$0\t", $html);
        $teks = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $teks = str_replace("\u{00A0}", ' ', $teks);

        return trim(preg_replace(['/[ \t]+\n/', '/\n{3,}/'], ["\n", "\n\n"], $teks));
    }

    /** id yang ditautkan sebuah halaman: ['item' => [...], 'gambar' => [...]] */
    public static function referensi(string $html): array
    {
        $out = ['item' => [], 'gambar' => []];
        preg_match_all('~wiki://(rak|buku|bab|halaman|gambar)/(\d+)~', $html, $m, PREG_SET_ORDER);
        foreach ($m as $r) {
            $out[$r[1] === 'gambar' ? 'gambar' : 'item'][(int) $r[2]] = (int) $r[2];
        }

        return $out;
    }

    // ------------------------------------------------------------------ HTML -> Markdown

    public static function keMarkdown(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        return trim(preg_replace('/\n{3,}/', "\n\n", self::md(self::urai($html), ''))) . "\n";
    }

    private static function md(DOMNode $n, string $indent): string
    {
        $out = '';
        foreach ($n->childNodes as $c) {
            if ($c->nodeType === XML_TEXT_NODE) {
                $t = preg_replace('/\s+/u', ' ', $c->nodeValue);
                $out .= $t === ' ' && ($out === '' || str_ends_with($out, "\n")) ? '' : $t;
                continue;
            }
            if (! $c instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($c->tagName);
            $isi = static fn () => self::md($c, $indent);
            $apit = static function (string $s, string $tanda): string {
                return preg_match('/^(\s*)(.*?)(\s*)$/su', $s, $m) && $m[2] !== '' ? $m[1] . $tanda . $m[2] . $tanda . $m[3] : $s;
            };

            // yang tidak punya padanan Markdown disimpan sebagai HTML supaya tidak hilang
            $apaAdanya = $c->hasAttribute('drawio-diagram') || in_array($tag, ['details', 'figure', 'dl'], true)
                || preg_match('/\bcallout\b/', $c->getAttribute('class'))
                || ($tag === 'table' && preg_match('~(col|row)span="[2-9]|<(ul|ol|pre|table|img)\b~i', self::isiHtml($c)));
            if ($apaAdanya) {
                $h5   = new HTML5(['disable_html_ns' => true]);
                $out .= "\n\n" . $h5->saveHTML($c) . "\n\n";
                continue;
            }

            switch ($tag) {
                case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                    $out .= "\n\n" . str_repeat('#', (int) $tag[1]) . ' ' . trim($isi()) . "\n\n";
                    break;
                case 'p': case 'div':
                    $out .= "\n\n" . trim($isi()) . "\n\n";
                    break;
                case 'br':
                    $out .= "  \n" . $indent;
                    break;
                case 'hr':
                    $out .= "\n\n---\n\n";
                    break;
                case 'strong': case 'b':
                    $out .= $apit($isi(), '**');
                    break;
                case 'em': case 'i':
                    $out .= $apit($isi(), '*');
                    break;
                case 's': case 'del': case 'strike':
                    $out .= $apit($isi(), '~~');
                    break;
                case 'code':
                    $out .= '`' . $c->textContent . '`';
                    break;
                case 'pre':
                    $kelas = $c->getAttribute('class');
                    if ($k = $c->getElementsByTagName('code')->item(0)) {
                        $kelas .= ' ' . $k->getAttribute('class');
                    }
                    $bahasa = preg_match('/language-([\w+#.-]+)/', $kelas, $m) ? $m[1] : '';
                    $pagar  = str_contains($c->textContent, '```') ? '````' : '```';
                    $out   .= "\n\n" . $pagar . $bahasa . "\n" . rtrim($c->textContent, "\n") . "\n" . $pagar . "\n\n";
                    break;
                case 'a':
                    $out .= '[' . trim($isi()) . '](' . $c->getAttribute('href') . ')';
                    break;
                case 'img':
                    $out .= '![' . $c->getAttribute('alt') . '](' . $c->getAttribute('src') . ')';
                    break;
                case 'blockquote':
                    $out .= "\n\n" . preg_replace('/^/m', '> ', trim($isi())) . "\n\n";
                    break;
                case 'ul': case 'ol':
                    $i    = max(1, (int) $c->getAttribute('start'));
                    $out .= $indent === '' ? "\n\n" : "\n";
                    foreach ($c->childNodes as $li) {
                        if (! $li instanceof DOMElement) {
                            continue;
                        }
                        $tanda = $tag === 'ol' ? ($i++) . '. ' : '- ';
                        $dalam = trim(self::md($li, $indent . str_repeat(' ', strlen($tanda))));
                        $out  .= $indent . $tanda . preg_replace('/\n{2,}(?=\s*(-|\d+\.) )/', "\n", $dalam) . "\n";
                    }
                    $out .= $indent === '' ? "\n" : '';
                    break;
                case 'input':
                    $out .= $c->hasAttribute('checked') ? '[x] ' : '[ ] ';
                    break;
                case 'table':
                    $baris = [];
                    foreach ($c->getElementsByTagName('tr') as $tr) {
                        $sel = [];
                        foreach ($tr->childNodes as $td) {
                            if ($td instanceof DOMElement) {
                                $sel[] = str_replace(['|', "\n"], ['\|', '<br>'], preg_replace('/\s*\n\s*/', "\n", trim(self::md($td, ''))));
                            }
                        }
                        $baris[] = $sel;
                    }
                    if ($baris) {
                        $lebar = max(array_map('count', $baris));
                        $out  .= "\n\n";
                        foreach ($baris as $i => $sel) {
                            $out .= '| ' . implode(' | ', array_pad($sel, $lebar, '')) . " |\n";
                            if ($i === 0) {
                                $out .= '|' . str_repeat(' --- |', $lebar) . "\n";
                            }
                        }
                        $out .= "\n";
                    }
                    break;
                default:
                    $out .= $isi();
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ Perbandingan revisi

    /** @return list<array{0:string,1:string}> [tanda, baris]; tanda: '=' sama, '-' dihapus, '+' ditambah */
    public static function banding(string $lama, string $baru): array
    {
        $a = explode("\n", self::teks($lama));
        $b = explode("\n", self::teks($baru));

        $awal = [];
        while ($a && $b && $a[0] === $b[0]) {
            $awal[] = ['=', array_shift($a)];
            array_shift($b);
        }
        $akhir = [];
        while ($a && $b && end($a) === end($b)) {
            array_unshift($akhir, ['=', array_pop($a)]);
            array_pop($b);
        }

        $n = count($a);
        $m = count($b);
        $tengah = [];
        if ($n * $m > 1500000) { // terlalu besar untuk dibandingkan per baris
            foreach ($a as $x) {
                $tengah[] = ['-', $x];
            }
            foreach ($b as $x) {
                $tengah[] = ['+', $x];
            }

            return array_merge($awal, $tengah, $akhir);
        }

        $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
            }
        }
        for ($i = $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                $tengah[] = ['=', $a[$i]];
                $i++;
                $j++;
            } elseif ($j >= $m || ($i < $n && $l[$i + 1][$j] >= $l[$i][$j + 1])) {
                $tengah[] = ['-', $a[$i++]];
            } else {
                $tengah[] = ['+', $b[$j++]];
            }
        }

        return array_merge($awal, $tengah, $akhir);
    }
}
