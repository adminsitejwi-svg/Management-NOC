<?php

namespace App\Services\Laporan;

use App\Models\DowntimePelanggan;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Laporan analitik Monthly Report dan Weekly Report: angka ringkasan dan grafik dari data yang sedang ditampilkan, dalam bentuk PDF. */
class AnalitikGangguan
{
    /** Satu warna untuk semua grafik, karena tiap grafik hanya punya satu ukuran. */
    public const WARNA = '#257de0';

    private const TERATAS = 8;

    /**
     * @param  Collection<int, DowntimePelanggan>  $data
     * @param  string  $satuan  "bulan" atau "minggu"
     * @param  string  $dipilih  "2026-12" atau tanggal hari Senin = grafik per tanggal, "semua" = grafik per bulan atau per minggu
     * @param  array<string, string>  $saring  keterangan saringan: judul => isi
     */
    public static function pdf(Collection $data, string $satuan, string $dipilih, string $judul, string $periode, array $saring): string
    {
        $folder = storage_path('framework/cache/dompdf');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $dompdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'fontDir' => $folder, 'fontCache' => $folder, 'defaultFont' => 'Helvetica']));
        $dompdf->loadHtml(view('downtime.analitik', [
            'a' => self::hitung($data, $satuan, $dipilih),
            'judul' => $judul,
            'periode' => $periode,
            'saring' => $saring,
            'dicetak' => CarbonImmutable::now(DowntimePelanggan::ZONA)->locale(app()->getLocale())->translatedFormat('j F Y H:i').' WIB',
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('img/speednet.png'))),
        ])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();
        $dompdf->getCanvas()->page_text(500, 812, __('Halaman').' {PAGE_NUM} / {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 8, [.4, .4, .4]);

        return $dompdf->output();
    }

    /**
     * @param  Collection<int, DowntimePelanggan>  $data
     * @return array<string, mixed>
     */
    public static function hitung(Collection $data, string $satuan, string $dipilih): array
    {
        $jumlah = $data->count();
        $total = (int) $data->sum('durasi_menit');
        $terlama = $data->sortByDesc('durasi_menit')->values();
        $waktu = self::perWaktu($data, $satuan, $dipilih);

        return [
            'jumlah' => $jumlah,
            'total' => $total,
            'rata' => $jumlah ? (int) round($total / $jumlah) : 0,
            'terlama' => $terlama->take(10),
            'backup' => $data->whereNotNull('backup_durasi_menit')->count(),
            'per' => $dipilih === 'semua' ? $satuan : 'tanggal',
            'waktu' => $waktu,
            'grafikJumlah' => self::kolom($waktu->pluck('jumlah', 'label')->all()),
            'grafikDurasi' => self::kolom($waktu->mapWithKeys(fn (array $w) => [$w['label'] => $w['menit'] / 60])->all()),
            'vendor' => self::kelompok($data, 'vendor', 'jumlah'),
            'layanan' => self::kelompok($data, 'jenis_layanan', 'jumlah'),
            'client' => self::kelompok($data, 'client', 'menit'),
            'solver' => self::kelompok($data, 'solver', 'jumlah'),
            'problem' => self::kelompok($data, 'problem', 'jumlah'),
        ];
    }

    /** "7 - 13 Desember 2026", "30 Nov - 6 Des 2026", "28 Des 2026 - 3 Jan 2027". */
    public static function namaMinggu(CarbonImmutable $senin): string
    {
        $senin = $senin->locale(app()->getLocale());
        $minggu = $senin->addDays(6);
        if ($senin->month === $minggu->month) {
            return $senin->format('j').' - '.$minggu->translatedFormat('j F Y');
        }

        return $senin->translatedFormat($senin->year === $minggu->year ? 'j M' : 'j M Y').' - '.$minggu->translatedFormat('j M Y');
    }

    /** 1.5 => "1,5" (Indonesia) atau "1.5" (Inggris). */
    public static function angka(float $n): string
    {
        [$koma, $ribuan] = app()->isLocale('en') ? ['.', ','] : [',', '.'];

        return number_format($n, fmod(round($n, 1), 1) == 0 ? 0 : 1, $koma, $ribuan);
    }

    /**
     * Jumlah dan lama gangguan per tanggal (atau per bulan, per minggu), termasuk yang kosong. Lamanya dihitung di tanggal mulainya.
     *
     * @return Collection<int, array{label: string, nama: string, jumlah: int, menit: int}>
     */
    private static function perWaktu(Collection $data, string $satuan, string $dipilih): Collection
    {
        $semua = $dipilih === 'semua';
        if ($semua && $data->isEmpty()) {
            return collect();
        }
        $minggu = $satuan === 'minggu';
        $awal = fn (string $t) => $minggu ? CarbonImmutable::parse($t)->startOfWeek(CarbonImmutable::MONDAY) : CarbonImmutable::parse($t)->startOfMonth();
        $isi = $data->groupBy(fn (DowntimePelanggan $d) => $semua ? $awal($d->start_time)->format('Y-m-d') : substr($d->start_time, 0, 10));
        $kini = $semua ? CarbonImmutable::parse($isi->keys()->min()) : $awal($minggu ? $dipilih : "{$dipilih}-01");
        $akhir = $semua ? CarbonImmutable::parse($isi->keys()->max()) : ($minggu ? $kini->addDays(6) : $kini->endOfMonth());
        // Paling banyak 24 bulan atau 18 minggu terakhir, supaya tulisannya tetap terbaca.
        if ($semua) {
            $kini = $kini->max($minggu ? $akhir->subWeeks(17) : $akhir->subMonths(23));
        }

        $hasil = collect();
        for ($kini = $kini->locale(app()->getLocale()); $kini->lte($akhir); $kini = $semua ? ($minggu ? $kini->addWeek() : $kini->addMonth()) : $kini->addDay()) {
            $d = $isi->get($kini->format('Y-m-d'), collect());
            $hasil->push([
                'label' => match (true) {
                    $semua => $kini->format($minggu ? 'd/m' : 'm/y'),
                    $minggu => $kini->translatedFormat('D j/n'),
                    default => $kini->format('j').' ', // spasi: kunci array tetap teks
                },
                'nama' => $semua && $minggu ? self::namaMinggu($kini) : $kini->translatedFormat($semua ? 'F Y' : 'j F Y'),
                'jumlah' => $d->count(),
                'menit' => (int) $d->sum('durasi_menit'),
            ]);
        }

        return $hasil;
    }

    /**
     * Dikelompokkan dari tulisannya; huruf besar/kecil dan spasi ganda diabaikan. Terbanyak dulu.
     *
     * @return array{urut: string, semua: int, baris: Collection<int, array{nama: string, jumlah: int, menit: int, persen: float}>}
     */
    private static function kelompok(Collection $data, string $kolom, string $urut): array
    {
        $semua = $data->groupBy(fn (DowntimePelanggan $d) => mb_strtolower(Str::squish((string) $d->$kolom)))
            ->map(fn (Collection $d) => ['nama' => Str::squish((string) $d->first()->$kolom) ?: '-', 'jumlah' => $d->count(), 'menit' => (int) $d->sum('durasi_menit')])
            ->sortBy([[$urut, 'desc'], ['nama', 'asc']])->values();
        $maks = max(1, (int) $semua->max($urut));

        return ['urut' => $urut, 'semua' => $semua->count(), 'baris' => $semua->take(self::TERATAS)->map(fn (array $k) => $k + ['persen' => $k[$urut] / $maks * 100])];
    }

    /**
     * Grafik batang tegak sebagai gambar SVG. Hanya nilai tertinggi yang ditulis, kecuali batangnya sedikit.
     *
     * @param  array<string, int|float>  $isi  label => nilai
     */
    private static function kolom(array $isi): string
    {
        [$lebar, $tinggi, $kiri, $atas, $bawah] = [700, 170, 34, 16, 20];
        $maks = max([0, ...$isi]);
        // Langkah sumbu yang enak dibaca: 1, 2, 5, 10, 20, 50, ...
        $langkah = 1;
        foreach ([1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000] as $langkah) {
            if ($maks <= $langkah * 4) {
                break;
            }
        }
        $puncak = max(1, (int) ceil($maks / $langkah)) * $langkah;
        $alas = $tinggi - $bawah;
        $y = fn (float $n) => round($alas - $n / $puncak * ($alas - $atas), 2);

        $svg = '';
        for ($n = 0; $n <= $puncak; $n += $langkah) {
            $svg .= '<line x1="'.$kiri.'" y1="'.$y($n).'" x2="'.$lebar.'" y2="'.$y($n).'" stroke="'.($n ? '#e7e7e7' : '#b5b5b5').'" stroke-width="1"/>'
                .self::tulis($kiri - 6, $y($n) + 3, self::angka($n), 'end');
        }
        $jarak = ($lebar - $kiri) / max(1, count($isi));
        $tebal = min(26, $jarak * .68);
        $tertulis = false;
        foreach (array_keys($isi) as $i => $label) {
            $nilai = $isi[$label];
            $tengah = $kiri + $jarak * ($i + .5);
            $svg .= self::tulis($tengah, $tinggi - 6, trim($label));
            if ($nilai <= 0) {
                continue;
            }
            [$x, $x2, $ujung] = [round($tengah - $tebal / 2, 2), round($tengah + $tebal / 2, 2), $y($nilai)];
            $r = round(min(4, $tebal / 2, $alas - $ujung), 2);
            $svg .= '<path fill="'.self::WARNA."\" d=\"M{$x} {$alas} L{$x} ".($ujung + $r)." Q{$x} {$ujung} ".($x + $r)." {$ujung} L".($x2 - $r)." {$ujung} Q{$x2} {$ujung} {$x2} ".($ujung + $r)." L{$x2} {$alas} Z\"/>";
            if (count($isi) <= 12 || ($nilai == $maks && ! $tertulis)) {
                $svg .= self::tulis($tengah, $ujung - 4, self::angka($nilai), 'middle', '#191919');
                $tertulis = true;
            }
        }

        return 'data:image/svg+xml;base64,'.base64_encode("<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$lebar}\" height=\"{$tinggi}\" viewBox=\"0 0 {$lebar} {$tinggi}\">{$svg}</svg>");
    }

    private static function tulis(float $x, float $y, string $teks, string $rata = 'middle', string $warna = '#666666'): string
    {
        return '<text x="'.round($x, 2).'" y="'.round($y, 2).'" font-family="Helvetica" font-size="10" fill="'.$warna.'" text-anchor="'.$rata.'">'.e($teks).'</text>';
    }
}
