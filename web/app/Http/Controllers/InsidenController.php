<?php

namespace App\Http\Controllers;

use App\Models\BarisInsiden;
use App\Models\LaporanInsiden;
use App\Services\Insiden\Surat;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Manajemen Insiden: Incident Report dengan fitur halaman RFO di portal dev.jwi.id (daftar, form, surat, PDF) tanpa kirim email. */
class InsidenController extends Controller
{
    private const WARNA = [
        'Resolved' => 'hijau', 'Monitoring' => 'biru', 'On Progress' => 'kuning', 'Pending' => 'merah',
    ];

    public function index(Request $request): View
    {
        $semua = LaporanInsiden::withCount('baris')->withMin('baris', 'waktu')->withMax('baris', 'waktu')->latest('id')->get();
        $saring = ['resolved' => ['status', 'Resolved']];
        $tampil = $this->tampil($request, $saring);

        $baris = ($tampil ? $semua->where(...$saring[$tampil]) : $semua)->values()->map(fn (LaporanInsiden $l) => [
            'id' => $l->id,
            'isi' => [
                $this->sel($l->nomor) + ['a' => route('insiden.lihat', $l)],
                $this->sel($l->pelanggan),
                $this->sel($l->perusahaan),
                $this->selWaktu($l->baris_min_waktu),
                $this->selWaktu($l->baris_max_waktu),
                ['t' => (string) $l->baris_count, 'u' => $l->baris_count],
                $this->sel($l->nama_head),
                $this->sel($l->status, true),
            ],
        ]);

        return view('insiden.index', [
            'baris' => $baris,
            'tampil' => $tampil,
            'jumlah' => $this->jumlah($semua, $saring),
        ]);
    }

    public function form(?LaporanInsiden $laporan = null): View
    {
        return view('insiden.form', [
            'l' => $laporan,
            'ttd' => $laporan ? Surat::tandaTangan($laporan) : null,
            'nomor' => $laporan->nomor ?? LaporanInsiden::nomorBaru(),
            'kronologi' => $laporan
                ? $laporan->baris->map(fn (BarisInsiden $b) => ['waktu' => $b->wib()->format('Y-m-d\TH:i'), 'informasi' => $b->informasi])->all()
                : [['waktu' => now(BarisInsiden::ZONA)->format('Y-m-d\TH:i'), 'informasi' => '']],
        ]);
    }

    public function simpan(Request $request, ?LaporanInsiden $laporan = null): RedirectResponse
    {
        // Nomor urut dari form bisa bolong setelah baris dihapus; susun ulang supaya pesan galatnya menunjuk baris yang benar.
        $request->merge(['baris' => is_array($request->input('baris')) ? array_values($request->input('baris')) : []]);
        $isi = $request->validate([
            'pelanggan' => ['required', 'string', 'max:150'],
            'perusahaan' => ['required', Rule::in(array_keys(Surat::PERUSAHAAN))],
            'status' => ['required', Rule::in(LaporanInsiden::STATUS)],
            'nama_head' => ['required', 'string', 'max:100'],
            'tanda_tangan' => ['nullable', 'file', 'extensions:png,jpg,jpeg', 'mimes:png,jpg', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'baris' => ['required', 'array', 'max:200'],
            'baris.*.waktu' => ['bail', 'required', 'date_format:Y-m-d\TH:i'],
            'baris.*.informasi' => ['required', 'string', 'max:10000'],
        ], [
            'baris.required' => __('Isi minimal satu baris kronologi.'),
            'tanda_tangan.extensions' => __('Tanda tangan harus PNG atau JPG.'),
            'tanda_tangan.mimes' => __('Tanda tangan harus PNG atau JPG.'),
            'tanda_tangan.max' => __('Tanda tangan maksimal 2 MB.'),
            'tanda_tangan.uploaded' => __('Tanda tangan gagal diunggah.'),
            'tanda_tangan.dimensions' => __('Ukuran gambar tanda tangan maksimal 4000 x 4000 piksel.'),
        ], [
            'pelanggan' => __('Nama Pelanggan'), 'perusahaan' => __('Perusahaan'), 'status' => __('Status'), 'nama_head' => __('Nama Head Of NOC'),
            'baris.*.waktu' => __('Tanggal Report'), 'baris.*.informasi' => __('Informasi'),
        ]);

        $baris = [];
        foreach ($isi['baris'] as $n => $b) {
            $baris[] = [
                'urutan' => $n + 1,
                'waktu' => CarbonImmutable::parse($b['waktu'], BarisInsiden::ZONA)->utc(),
                'informasi' => str_replace("\r\n", "\n", $b['informasi']),
            ];
        }
        unset($isi['baris'], $isi['tanda_tangan']);
        $isi['stempel'] = $request->boolean('stempel');

        if ($berkas = $request->file('tanda_tangan')) {
            $isi['tanda_tangan'] = $berkas->storeAs('insiden', Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
            if (! $isi['tanda_tangan']) {
                throw ValidationException::withMessages(['tanda_tangan' => __('Tanda tangan gagal disimpan.')]);
            }
        } elseif ($request->boolean('hapus_tanda_tangan')) {
            $isi['tanda_tangan'] = null;
        }
        $lama = array_key_exists('tanda_tangan', $isi) ? $laporan?->tanda_tangan : null;

        $pesan = $laporan ? 'Incident Report :x berhasil diperbarui.' : 'Incident Report :x berhasil ditambahkan.';
        // Dua orang yang menyimpan bersamaan bisa mendapat nomor yang sama; coba lagi dengan nomor berikutnya.
        $laporan = retry(3, fn () => DB::transaction(function () use ($laporan, $isi, $baris) {
            if ($laporan) {
                $laporan->update($isi);
                $laporan->baris()->delete();
            } else {
                $laporan = LaporanInsiden::create($isi + ['nomor' => LaporanInsiden::nomorBaru()]);
            }
            $laporan->baris()->createMany($baris);

            return $laporan;
        }), 50, fn ($e) => $e instanceof UniqueConstraintViolationException);
        if ($lama) {
            Storage::disk('local')->delete($lama);
        }

        return to_route('insiden')->with('sukses', __($pesan, ['x' => $laporan->nomor]));
    }

    public function hapus(LaporanInsiden $laporan): RedirectResponse
    {
        $laporan->delete();
        if ($laporan->tanda_tangan) {
            Storage::disk('local')->delete($laporan->tanda_tangan);
        }

        return to_route('insiden')->with('sukses', __('Incident Report :x berhasil dihapus.', ['x' => $laporan->nomor]));
    }

    public function lihat(LaporanInsiden $laporan): View
    {
        return view('insiden.lihat', ['l' => $laporan, 'surat' => Surat::html($laporan)]);
    }

    public function pdf(LaporanInsiden $laporan): Response
    {
        $nama = Surat::namaFile($laporan);

        return response(Surat::pdf($laporan), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace(['%', '"'], '', Str::ascii($nama)).'"; filename*=UTF-8\'\''.rawurlencode($nama),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Kartu yang diklik (?tampil=...); selain pilihan yang ada berarti semua data. */
    private function tampil(Request $request, array $saring): string
    {
        $pilihan = $request->query('tampil');

        return is_string($pilihan) && isset($saring[$pilihan]) ? $pilihan : '';
    }

    private function jumlah(iterable $semua, array $saring): array
    {
        return ['' => count($semua)] + array_map(fn (array $s) => $semua->where(...$s)->count(), $saring);
    }

    /** Satu sel tabel untuk js/sla.js: t = teks, u = nilai pengurut, w = warna lencana, a = tautan. */
    private function sel(?string $teks, bool $lencana = false): array
    {
        $tampil = $lencana ? __($teks) : ($teks ?? '-');

        return ['t' => $tampil, 'u' => $teks === null ? '' : $tampil] + ($lencana ? ['w' => self::WARNA[$teks]] : []);
    }

    private function selWaktu(?string $utc): array
    {
        return $utc ? ['t' => $this->wib($utc)->locale(app()->getLocale())->translatedFormat('j F Y H:i'), 'u' => $utc] : ['t' => '-', 'u' => ''];
    }

    private function wib(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone(BarisInsiden::ZONA);
    }
}
