{{-- Surat Incident Report untuk halaman View dan PDF; ukurannya diambil dari "Incident Report PT. Dharma Satya Nusantara.docx".
     Isinya selalu bahasa Indonesia. $pdf = dokumen utuh untuk dompdf, kop dan alamatnya berulang di setiap halaman. --}}
@php
    // Pas di dalam kotak tanpa mengubah perbandingan gambarnya.
    $pas = function (array $g, float $lebar, float $tinggi) {
        $skala = min($lebar / $g['lebar'], $tinggi / $g['tinggi']);

        return sprintf('width:%.2Fpt;height:%.2Fpt', $g['lebar'] * $skala, $g['tinggi'] * $skala);
    };
    // Tepat di tengah kotak tanda tangan 90 x 57 pt; tanda tangan digambar di atas stempel.
    $tengah = function (array $g, float $lebar, float $tinggi) {
        $skala = min($lebar / $g['lebar'], $tinggi / $g['tinggi']);
        [$w, $h] = [$g['lebar'] * $skala, $g['tinggi'] * $skala];

        return sprintf('left:%.2Fpt;top:%.2Fpt;width:%.2Fpt;height:%.2Fpt', 9 + (90 - $w) / 2, (57 - $h) / 2, $w, $h);
    };
    // dompdf mengalikan line-height dengan tinggi huruf Times New Roman (1,15 x 1,1), jadi nilainya dibagi dulu.
    $baris = fn (float $pt) => 'line-height:'.round($pdf ? $pt / 1.267 : $pt, 2).'pt';
@endphp
@if ($pdf)
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Incident Report {{ $l->pelanggan }}</title>
<style>
    @page { margin: 72.4pt 53pt 77pt 72.4pt; }
    body { margin: 0; }
    .surat-logo { position: fixed; top: -59pt; right: -28.4pt; width: 207pt; }
    .surat-alamat { position: fixed; bottom: -40pt; left: 0; height: 41pt; }
@else
<style>
    .surat { position: relative; box-sizing: border-box; width: 595.3pt; min-height: 841.9pt; padding: 72.4pt 53pt 90pt 72.4pt; background: #fff; }
    .surat-logo { position: absolute; top: 13.4pt; right: 24.6pt; }
    .surat-alamat { position: absolute; bottom: 30pt; left: 72.4pt; }
@endif
    .surat { color: #000; font-family: surat, "Times New Roman", Times, serif; font-size: 12pt; {{ $baris(13.8) }}; }
    .surat-logo { text-align: right; }
    .surat-alamat small { font-size: 11pt; }
    .surat h1 { width: 457pt; margin: 12pt 0 11.5pt; color: #000; font-family: inherit; font-size: 10pt; font-weight: bold; {{ $baris(11.5) }}; text-align: center; }
    .surat table { width: 468pt; border-collapse: collapse; {{ $pdf ? '' : 'table-layout: fixed;' }} }
    /* Lebar kolom 148,25 dan 319,75 pt sudah termasuk padding; dompdf selalu menghitungnya di luar width. */
    .surat td { box-sizing: content-box; width: 287.35pt; height: 17.7pt; padding: 0 27pt 0 5.4pt; border: .5pt solid #000; color: #000; font-size: 10pt; {{ $baris(11.6) }}; text-align: left; vertical-align: top; white-space: pre-wrap; overflow-wrap: anywhere; }
    .surat td:first-child { width: 137.45pt; padding-right: 5.4pt; }
    .surat td.tengah { width: 240.35pt; padding: 0 74pt 0 5.4pt; text-align: center; }
    .surat tr.sambung td { border-top: 0; }
    .surat tr.lanjut td { border-bottom: 0; }
    .surat-ttd { margin-top: 28pt; page-break-inside: avoid; }
    .surat-ttd div { position: relative; height: 58pt; }
    .surat-ttd img { position: absolute; }
    .surat-stempel { opacity: .85; }
</style>
@if ($pdf)
</head>
@endif
{{-- Di PDF, kop dan alamat harus langsung di dalam body supaya berulang di setiap halaman. --}}
<{{ $pdf ? 'body' : 'div' }} class="surat">
    <div class="surat-logo"><img src="{{ $logo['src'] }}" style="{{ $pas($logo, 207, 42) }}" alt="{{ $l->perusahaan }}"></div>
    <div class="surat-alamat">{{ $nama }}<br>{{ App\Services\Insiden\Surat::ALAMAT[0] }}<br><small>{{ App\Services\Insiden\Surat::ALAMAT[1] }}</small></div>
    <h1>Incident Report {{ $l->pelanggan }}</h1>
    <table>
        <tr><td>Tanggal Report</td><td class="tengah">Informasi</td></tr>
        @foreach ($potongan as $b)
            <tr class="{{ $b['awal'] ? '' : 'sambung' }} {{ $b['akhir'] ? '' : 'lanjut' }}"><td>{{ $b['waktu'] }}</td><td>{{ $b['informasi'] }}</td></tr>
        @endforeach
    </table>
    <div class="surat-ttd">
        {{ preg_replace('/^PT /', 'PT. ', $nama) }}
        <div>
            @if ($l->stempel)<img class="surat-stempel" src="{{ $logo['src'] }}" style="{{ $tengah($logo, 90, 40) }}" alt="Stempel {{ $l->perusahaan }}">@endif
            @if ($ttd)<img src="{{ $ttd['src'] }}" style="{{ $tengah($ttd, 90, 57) }}" alt="Tanda tangan {{ $l->nama_head }}">@endif
        </div>
        {{ $l->nama_head }}<br>{{ App\Services\Insiden\Surat::JABATAN }}
    </div>
</{{ $pdf ? 'body' : 'div' }}>
@if ($pdf)
</html>
@endif
