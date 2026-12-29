<?php

use App\Services\Wiki\WikiData;

/** Fungsi bantu tampilan wiki (resources/views/wiki/*.php) */

if (! function_exists('wk_token')) {
    function wk_token(): string
    {
        return (string) csrf_field();
    }

    /**
     * Tampilan wiki. Data halaman ikut terbawa ke bagian-bagian di dalamnya, seperti view() di portal;
     * $baru = true memulai halaman baru.
     */
    function wk_view(string $nama, array $data = [], bool $baru = false): string
    {
        static $semua = [];
        $semua = $baru ? $data : array_merge($semua, $data);

        return view('wiki.' . $nama, $semua)->render();
    }

    /** Alamat item */
    function wk_url(array $i): string
    {
        return url('wiki/' . $i['tipe'] . '/' . $i['id']);
    }

    /** Tombol yang mengirim POST (hapus, pulihkan, favorit, ...), dengan konfirmasi bila $tanya diisi */
    function wk_post(string $jalur, string $isi, string $kelas = 'wk-btn', ?string $tanya = null, array $data = [], string $atribut = ''): string
    {
        $h = '<form method="post" action="' . url('wiki/' . $jalur) . '" class="wk-form1"' . ($tanya ? ' data-tanya="' . e($tanya) . '"' : '') . '>' . wk_token();
        foreach ($data as $k => $v) {
            $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
        }

        return $h . '<button type="submit" class="' . $kelas . '" ' . $atribut . '>' . $isi . '</button></form>';
    }

    /** "5 menit lalu" + tanggal lengkap di tooltip */
    function wk_waktu(?string $t): string
    {
        if (! $t) {
            return '-';
        }
        $d = max(0, time() - strtotime($t));
        foreach ([31536000 => 'tahun', 2592000 => 'bulan', 604800 => 'minggu', 86400 => 'hari', 3600 => 'jam', 60 => 'menit'] as $s => $n) {
            if ($d >= $s) {
                return '<time datetime="' . e($t) . '" title="' . date('d-m-Y H:i', strtotime($t)) . '">' . intdiv($d, $s) . ' ' . $n . ' lalu</time>';
            }
        }

        return '<time title="' . date('d-m-Y H:i', strtotime($t)) . '">baru saja</time>';
    }

    /** Baris item: ikon berwarna + judul (+ keterangan) */
    function wk_item(array $i, string $ket = '', bool $ringkas = false): string
    {
        return '<a href="' . wk_url($i) . '" class="wk-item t-' . $i['tipe'] . ($ringkas ? ' ringkas' : '') . '"><i class="ti ' . WikiData::TIPE[$i['tipe']][1] . '"></i><span><b>' . e($i['judul']) . '</b>'
            . ($ket !== '' ? '<small>' . $ket . '</small>' : '') . '</span></a>';
    }

    /** Lokasi item: Buku › Bab */
    function wk_lokasi(WikiData $w, array $i): string
    {
        $out = [];
        foreach (['buku_id', 'bab_id'] as $k) {
            if (! empty($i[$k]) && ($p = $w->induk((int) $i[$k])) && $w->boleh($p)) {
                $out[] = e($p['judul']);
            }
        }

        return implode(' › ', $out);
    }

    /** Tebalkan kata yang dicari */
    function wk_sorot(string $teks, array $kata): string
    {
        $teks = e($teks);
        if (! $kata) {
            return $teks;
        }
        $pola = implode('|', array_map(static fn ($k) => preg_quote(e($k), '~'), $kata));

        return preg_replace('~(' . $pola . ')~iu', '<mark>$1</mark>', $teks) ?? $teks;
    }

    function wk_ukuran(int $b): string
    {
        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }

    function wk_kosong(string $teks, string $ikon = 'ti-inbox'): string
    {
        return '<p class="wk-kosong"><i class="ti ' . $ikon . '"></i>' . e($teks) . '</p>';
    }
}
