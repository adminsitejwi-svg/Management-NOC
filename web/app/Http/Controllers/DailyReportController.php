<?php

namespace App\Http\Controllers;

use App\Models\DailyReport;
use App\Services\Laporan\ExcelHarian;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Report Management > Daily Report: laporan kegiatan harian per karyawan, isi dan Excel-nya sama dengan "Daily Report Fahri 09 Maret 2026.xlsx". */
class DailyReportController extends Controller
{
    private const FOLDER = 'daily-report';

    public function index(): View
    {
        $semua = DailyReport::orderByDesc('tanggal')->orderByDesc('id')->get();
        $sel = fn (string $t, string|float|null $u = null) => ['t' => $t, 'u' => $u ?? $t];

        return view('harian.index', [
            'daftarBulan' => $semua->map(fn (DailyReport $d) => substr($d->tanggal, 0, 7))->unique()
                ->mapWithKeys(fn (string $b) => [$b => CarbonImmutable::parse("{$b}-01")->locale(app()->getLocale())->translatedFormat('F Y')]),
            'baris' => $semua->map(fn (DailyReport $d) => [
                'id' => $d->id,
                'bulan' => substr($d->tanggal, 0, 7),
                'isi' => [
                    $sel($d->tanggalTeks(), $d->tanggal), $sel($d->nama), $sel($d->departemen), $sel($d->jabatan), $sel($d->manager),
                    $sel(DailyReport::pukul($d->shift_mulai), $d->shift_mulai), $sel(DailyReport::pukul($d->shift_selesai), $d->shift_selesai),
                    $sel(number_format($jam = DailyReport::jam($d->shift_mulai, $d->shift_selesai), 2), $jam),
                    $sel($d->lokasi), $sel((string) count($d->kegiatan), count($d->kegiatan)), $sel((string) count($d->lampiran), count($d->lampiran)),
                ],
            ]),
        ]);
    }

    public function lihat(DailyReport $laporan): View
    {
        return view('harian.lihat', ['d' => $laporan]);
    }

    public function form(Request $request, ?DailyReport $laporan = null): View
    {
        $terakhir = $laporan ? null : $this->terakhir($request);

        return view('harian.form', [
            'd' => $laporan,
            'data' => $laporan?->toArray() ?? ($terakhir?->only(DailyReport::TETAP) ?? ['nama' => $request->user()->name]) + [
                'tanggal' => CarbonImmutable::now(DailyReport::ZONA)->format('Y-m-d'),
            ],
            'ttdTerakhir' => $laporan ? null : $this->terakhir($request, true),
        ]);
    }

    public function simpan(Request $request, ?DailyReport $laporan = null): RedirectResponse
    {
        $lama = array_column($laporan->lampiran ?? [], 'gambar');
        $gambar = ['bail', 'nullable', 'file', 'extensions:png,jpg,jpeg', 'mimes:png,jpg,jpeg', 'max:5120'];
        $teks = fn (int $maks) => ['required', 'string', "max:{$maks}"];
        $l = DailyReport::LABEL;
        $isi = $request->validate([
            'nama' => $teks(150), 'departemen' => $teks(150), 'jabatan' => $teks(150), 'manager' => $teks(150),
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'shift_mulai' => ['required', 'date_format:H:i'], 'shift_selesai' => ['required', 'date_format:H:i'],
            'lokasi' => $teks(200), 'kontak' => $teks(255),
            'kegiatan' => ['required', 'array', 'max:50'],
            'kegiatan.*' => ['array:kegiatan,mulai,selesai,catatan'],
            'kegiatan.*.kegiatan' => $teks(2000),
            'kegiatan.*.mulai' => ['required', 'date_format:H:i'], 'kegiatan.*.selesai' => ['required', 'date_format:H:i'],
            'kegiatan.*.catatan' => ['nullable', 'string', 'max:2000'],
            'lampiran' => ['array', 'max:10'],
            'lampiran.*' => ['array:keterangan,lama,gambar'],
            'lampiran.*.keterangan' => $teks(1000),
            'lampiran.*.lama' => ['nullable', 'string', Rule::in(array_map(basename(...), $lama))],
            'lampiran.*.gambar' => ['required_without:lampiran.*.lama', ...$gambar],
            'tanda_tangan' => $gambar,
        ], [
            'kegiatan.required' => __('Isi minimal satu Activity / Task.'),
            'lampiran.*.gambar.required_without' => __('Pilih gambar untuk setiap lampiran.'),
            '*.mimes' => __('Gambar harus PNG atau JPG.'), '*.extensions' => __('Gambar harus PNG atau JPG.'),
            '*.max.file' => __('Gambar maksimal 5 MB.'), '*.uploaded' => __('Gambar gagal diunggah.'),
        ], array_diff_key($l, ['kegiatan' => 1, 'mulai' => 1, 'selesai' => 1, 'catatan' => 1]) + [
            'kegiatan.*.kegiatan' => $l['kegiatan'], 'kegiatan.*.mulai' => $l['mulai'], 'kegiatan.*.selesai' => $l['selesai'], 'kegiatan.*.catatan' => $l['catatan'],
            'lampiran.*.keterangan' => __('Keterangan lampiran'), 'lampiran.*.gambar' => __('Gambar lampiran'),
        ]);

        $baru = [];
        $simpan = function (UploadedFile $f, string $kolom) use (&$baru) {
            $nama = $f->storeAs(self::FOLDER, Str::lower(Str::ulid()).'.'.($f->guessExtension() === 'png' ? 'png' : 'jpg'), 'local');
            if (! $nama) {
                Storage::disk('local')->delete($baru);
                throw ValidationException::withMessages([$kolom => __('Gambar gagal diunggah.')]);
            }

            return $baru[] = $nama;
        };

        // Urutan hasil validate() bisa berubah kalau ada isian yang hanya terisi di sebagian baris.
        ksort($isi['kegiatan']);
        $isi['kegiatan'] = array_values(array_map(fn (array $k) => ['kegiatan' => $k['kegiatan'], 'mulai' => $k['mulai'], 'selesai' => $k['selesai'], 'catatan' => $k['catatan'] ?? null], $isi['kegiatan']));
        $lampiran = $isi['lampiran'] ?? [];
        ksort($lampiran);
        $isi['lampiran'] = [];
        foreach ($lampiran as $i => $x) {
            $isi['lampiran'][] = ['keterangan' => $x['keterangan'], 'gambar' => isset($x['gambar']) ? $simpan($x['gambar'], "lampiran.{$i}.gambar") : self::FOLDER.'/'.$x['lama']];
        }

        $ttd = $laporan?->tanda_tangan;
        if ($f = $request->file('tanda_tangan')) {
            $ttd = $simpan($f, 'tanda_tangan');
        } elseif ($request->boolean('hapus_tanda_tangan')) {
            $ttd = null;
        } elseif (! $laporan && $request->boolean('pakai_tanda_tangan') && $asal = $this->terakhir($request, true)?->tanda_tangan) {
            // Disalin, supaya laporan lama yang dihapus tidak ikut menghapus tanda tangan di laporan ini.
            $salinan = self::FOLDER.'/'.Str::lower(Str::ulid()).'.'.pathinfo($asal, PATHINFO_EXTENSION);
            $ttd = Storage::disk('local')->copy($asal, $salinan) ? $baru[] = $salinan : null;
        }
        $isi['tanda_tangan'] = $ttd;

        $buang = array_diff([...$lama, $laporan?->tanda_tangan], [...array_column($isi['lampiran'], 'gambar'), $ttd, null]);
        $laporan ? $laporan->update($isi) : $laporan = DailyReport::create($isi + ['user_id' => $request->user()->id]);
        Storage::disk('local')->delete($buang);

        return to_route('daily-report.lihat', $laporan)->with('sukses', __($laporan->wasRecentlyCreated ? 'Daily Report :x berhasil ditambahkan.' : 'Daily Report :x berhasil diperbarui.', ['x' => $this->sebutan($laporan)]));
    }

    public function hapus(DailyReport $laporan): RedirectResponse
    {
        $laporan->delete();
        Storage::disk('local')->delete(array_filter([$laporan->tanda_tangan, ...array_column($laporan->lampiran, 'gambar')]));

        return to_route('daily-report')->with('sukses', __('Daily Report :x berhasil dihapus.', ['x' => $this->sebutan($laporan)]));
    }

    public function excel(DailyReport $laporan): Response
    {
        $nama = $laporan->namaFile();

        return response(ExcelHarian::buat($laporan), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['%', '"'], '', Str::ascii($nama)).'"; filename*=UTF-8\'\''.rawurlencode($nama),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Gambar lampiran atau tanda tangan milik laporan itu. */
    public function gambar(DailyReport $laporan, string $berkas): Response
    {
        $nama = self::FOLDER.'/'.$berkas;
        abort_unless(in_array($nama, [$laporan->tanda_tangan, ...array_column($laporan->lampiran, 'gambar')], true) && Storage::disk('local')->exists($nama), 404);

        return Storage::disk('local')->response($nama, null, [
            'Content-Type' => str_ends_with($nama, '.png') ? 'image/png' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** Laporan terakhir yang dibuat akun ini. */
    private function terakhir(Request $request, bool $bertandaTangan = false): ?DailyReport
    {
        return DailyReport::where('user_id', $request->user()->id)->when($bertandaTangan, fn ($q) => $q->whereNotNull('tanda_tangan'))->orderByDesc('tanggal')->orderByDesc('id')->first();
    }

    private function sebutan(DailyReport $d): string
    {
        return "{$d->nama} - {$d->tanggalTeks()}";
    }
}
